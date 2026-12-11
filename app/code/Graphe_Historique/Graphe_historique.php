<?php
// La page d'un graphe ne doit JAMAIS être servie depuis le cache du navigateur :
// une page en cache masquerait les évolutions de l'interface —
// mêmes en-têtes que index.php
include_once __DIR__ . '/../Utils/CacheUtils.php';
envoyerEntetesNoCache();
?>
<!DOCTYPE html>

<?php 

/**
 * =====================================================================
 *  Graphe_historique.php - Affichage du graphique historique des températures
 * 
 *  Ce script génère un graphique interactif (Apache ECharts) affichant
 *  l'historique des températures et états de la PAC sur une période
 *  sélectionnée par l'utilisateur.
 *  
 *  Fonctionnalités :
 *  - Sélection de la période via formulaire (dates de début et de fin)
 *  - Affichage de multiples séries de données (températures, consignes, modulation, résistances)
 *  - Zoom et navigation temporelle (molette, glisser, sélection au rectangle, curseur)
 *  - Légende permettant d'afficher / masquer chaque courbe
 *  - Tooltip personnalisé avec calcul de différences de température
 * =====================================================================
 */

        // Récupération des zones de saisie dans les variables — fonction
        // partagée valeurPost() : paramètre absent => valeur par
        // défaut, jamais de notice PHP sur un appel direct de la page.
        // Période saisie : dates de début ET de fin, durée libre dans le
        // respect des dates disponibles en base (bornage appliqué dans
        // la page de paramétrage)
        include_once __DIR__ . '/../Utils/RequeteUtils.php';
        $Date_Debut_graphe_formulaire = valeurPost('Date_Debut_graphe', '');
        $Date_Fin_graphe_formulaire   = valeurPost('Date_Fin_graphe', '');

        // Validation serveur des deux dates saisies :
        // format « Y-m-d » strict et ordre début ≤ fin. Toute anomalie
        // est refusée, journalisée en ERREUR et le graphe n'est pas généré
        // (même politique que le graphe loi d'eau)
        include_once __DIR__ . '/../Utils/JournalUtils.php';

        $Date_Debut_graphe = DateTime::createFromFormat('Y-m-d', $Date_Debut_graphe_formulaire, new DateTimeZone('Europe/Paris'));
        $Erreurs_debut = DateTime::getLastErrors();
        $Date_Fin_graphe = DateTime::createFromFormat('Y-m-d', $Date_Fin_graphe_formulaire, new DateTimeZone('Europe/Paris'));
        $Erreurs_fin = DateTime::getLastErrors();

        $Periode_valide = (    $Date_Debut_graphe !== false
                            && $Date_Fin_graphe !== false
                            && ($Erreurs_debut === false || (!$Erreurs_debut['warning_count'] && !$Erreurs_debut['error_count']))
                            && ($Erreurs_fin === false || (!$Erreurs_fin['warning_count'] && !$Erreurs_fin['error_count']))
                            && $Date_Debut_graphe <= $Date_Fin_graphe );

        if (!$Periode_valide):
              journaliser('Période graphe historique invalide : début « '
                  . htmlspecialchars($Date_Debut_graphe_formulaire) . ' », fin « '
                  . htmlspecialchars($Date_Fin_graphe_formulaire)
                  . ' » (dates attendues au format AAAA-MM-JJ, début avant ou égal à la fin)', 'ERREUR');
              echo 'Période invalide : la date de début doit précéder ou égaler la date de fin (format AAAA-MM-JJ). Consultez le journal de l\'application.';
              exit;
        endif;

        // Formatage des bornes de période au format attendu (2022-10-19 17:34:27) :
        // la période est bornée au jour (début à 0 h, fin à 23 h 59 min 59 s)

        $Date_Debut_graphe -> setTime(0, 0, 0);
        $Date_Fin_graphe -> setTime(23, 59, 59);

        $Date_Debut_graphe_string = date_format($Date_Debut_graphe, 'Y-m-d H:i:s');
        $Date_Fin_graphe_string   = date_format($Date_Fin_graphe, 'Y-m-d H:i:s');

        // Journalisation de la sollicitation : chaque affichage du
        // graphe historique est tracé dans le journal mensuel, avec la période
        // demandée, via le chargeur JournalUtils déjà inclus plus haut
        journaliser('Sollicitation du graphe historique : du ' . $Date_Debut_graphe_string
            . ' au ' . $Date_Fin_graphe_string);

        include_once __DIR__ . '/../Variables/Variables_Graphes.php';
        include_once __DIR__ . '/Donnees_graphe_historique.php';
?>

<html>

    <head>

        <title>Graphique historique</title>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <!-- Les styles de la page (conteneur du graphe et tooltip) sont centralisés dans Graphe_historique_style.css -->
        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo($Version_cache) ?>" type="text/css" media="screen" />
        <link rel="stylesheet" href="/app/styles/Graphe_historique_style.css<?php echo($Version_cache) ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php include_once __DIR__ . '/../Utils/NavigationUtils.php'; echo baliseScriptTheme() ?>

        <script type="text/javascript" src= "<?php echo($Echarts.$Version_cache) ?>" ></script>
        <!-- Thème ECharts commun à tous les graphes de l'application (palette, fond sombre, tooltips) -->
        <script type="text/javascript" src="/app/scripts/ECharts_Commun.js<?php echo($Version_cache) ?>"></script>

        <!-- Graphique températures-->
        <script type="text/javascript">

                // Données brutes des relevés : [timestamp, consigne ambiante, consigne ECS,
                // consigne PAC, T°C extérieure, T°C ambiante, T°C départ, T°C retour, T°C ECS,
                // modulation, résistance PAC (champs 20+21), résistance ECS].
                // Les 9 séries continues lisent directement ces relevés via le dataset ECharts
                // (pas de recopie du timestamp dans 9 tableaux séparés) ; seules les séries tout
                // ou rien sont extraites ici, pour être compressées par paliers.
                var i = 0;

                var Donnees = <?php echo $Donnees_graphe_json ?>;

                var Donnees_20_21 = [];
                var Donnees_22 = [];
                var dataLength = Donnees.length;

                for (i; i < dataLength; i += 1) {
                        Donnees_20_21.push([Donnees[i][0] , Donnees[i][10]]);
                        Donnees_22.push([Donnees[i][0] , Donnees[i][11]]);
                };

                // Repère temporel de toutes les données : lecture du tooltip (recherche du relevé
                // le plus proche) et bornes de la fenêtre de zoom
                var Timestamps = Donnees.map(function (mesure) { return mesure[0]; });
                var Timestamp_mini = Timestamps[0];
                var Timestamp_maxi = Timestamps[Timestamps.length - 1];

                // Mois et jours français utilisés pour les axes et le tooltip
                var Mois_courts = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
                var Mois_long = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
                var Jours_courts = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];
                var Jours_longs = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

        </script>

        <!-- Script principal du graphe historique : tooltip détaillé, légende,
             zoom et plages prédéfinies, avec la bibliothèque Apache ECharts -->
        <script type="text/javascript">

                //Date complète en français : « lundi 3 mars 2025 »
                function formaterDateComplete(timestamp) {

                        var date = new Date(timestamp);

                        return Jours_longs[date.getDay()] + ' ' + date.getDate() + ' ' + Mois_long[date.getMonth()] + ' ' + date.getFullYear();
                }

                //Heure au format « 14:27:05 »
                function formaterHeure(timestamp) {

                        var date = new Date(timestamp);

                        return ('0' + date.getHours()).slice(-2) + ':' + ('0' + date.getMinutes()).slice(-2) + ':' + ('0' + date.getSeconds()).slice(-2);
                }

                var graphe;

                //Étendue temporelle visible sur l'axe X (mise à jour à chaque zoom)
                var Etendue_visible = Timestamp_maxi - Timestamp_mini;

                //État de sélection de la légende (nom de série -> sélectionnée ou non) : mis à jour
                //uniquement à chaque clic sur une entrée de légende, pour éviter au tooltip de relire
                //l'option complète du graphe à chaque mouvement de souris (appel coûteux)
                var Legend_selection = {};

                //Recherche dichotomique du premier timestamp supérieur ou égal à la borne
                function chercherIndex(timestamp) {

                        var bas = 0;
                        var haut = Timestamps.length;

                        while (bas < haut) {
                                var milieu = (bas + haut) >> 1;
                                if (Timestamps[milieu] < timestamp) {
                                        bas = milieu + 1;
                                } else {
                                        haut = milieu;
                                }
                        }

                        return bas;
                }

                //Recherche dichotomique du relevé le plus proche d'un temps donné :
                //le tooltip se base sur les relevés bruts, il affiche donc toujours
                //toutes les courbes, quelle que soit la position du curseur
                function chercherIndexProche(timestamp) {

                        if (Timestamps.length === 0) return -1;

                        var haut = chercherIndex(timestamp);
                        var bas;

                        if (haut >= Timestamps.length) {            //Curseur au-delà du dernier relevé (théoriquement impossible, l'axe étant borné par les données) : dernier relevé
                                return Timestamps.length - 1;
                        }

                        bas = Math.max(0, haut - 1);

                        if (Math.abs(Timestamps[bas] - timestamp) <= Math.abs(Timestamps[haut] - timestamp)) {
                                return bas;
                        }

                        return haut;
                }

                //Met à jour « Etendue_visible » : durée couverte par la fenêtre de zoom courante,
                //utilisée pour choisir la granularité et le format des repères de dates de l'axe X.
                //L'événement « dataZoom » apporte lui-même la position de la fenêtre (une entrée par
                //composant de zoom synchronisé dans son « lot ») : pas besoin de relire l'option
                //complète du graphe, appel coûteux (clonage de toutes les données)
                function majEtendueVisible(evenement) {

                        if (!graphe || Timestamps.length === 0) return;

                        var entree = null;

                        if (evenement && evenement.batch) {
                                //Lot d'un zoom émis par ECharts (molette, glisser, curseur) : lecture de l'entrée du curseur de navigation
                                var i = 0;
                                for (i; i < evenement.batch.length; i += 1) {
                                        if (evenement.batch[i].dataZoomId === 'zoom_curseur') {
                                                entree = evenement.batch[i];
                                        };
                                };
                        } else if (evenement && (evenement.start !== undefined || evenement.startValue !== undefined)) {
                                //Zoom demandé directement par dispatchAction
                                entree = evenement;
                        }

                        if (!entree) {
                                //Aucune position apportée par l'événement (appel initial, lot sans entrée du curseur) :
                                //lecture de l'option en repli, ponctuelle et hors déplacement de souris
                                entree = graphe.getOption().dataZoom[1];
                        }

                        var etendue = Timestamp_maxi - Timestamp_mini;
                        var debut, fin;

                        if (entree.startValue !== undefined && entree.startValue !== null) {
                                debut = entree.startValue;
                                fin = entree.endValue;
                        } else {
                                debut = Timestamp_mini + etendue * entree.start / 100;
                                fin = Timestamp_mini + etendue * entree.end / 100;
                        }

                        Etendue_visible = fin - debut;

                        //Application de la granularité des repères aux 2 axes X :
                        //« splitNumber » = nombre cible de repères selon la règle choisie ;
                        //ECharts choisit alors un pas « beau » proche (1 h, 6 h, 1 jour,
                        //1 semaine, 1 mois...), aligné en heure locale (0:00, heure pile,
                        //lundi 0:00, 1er du mois...). « axisLabel.interval » n'est pas
                        //utilisé ici : ECharts l'ignore sur un axe « time »
                        var granularite = choisirGranularite(Etendue_visible);
                        var nb_reperes = nombreReperes(granularite, Etendue_visible);

                        graphe.setOption({
                                xAxis: [{ splitNumber: nb_reperes }, { splitNumber: nb_reperes }]
                        });
                }

                //Granularité des repères de l'axe X selon l'étendue visible :
                //1 repère par jour à 0:00 entre 5 et 31 jours (24 à 31 repères pour un range
                //d'environ 1 mois), 1 repère par heure entre 5 et 15 h (10 à 15 étiquettes
                //« 12:00 » pour un range d'environ 1 jour), etc.
                function choisirGranularite(etendue) {

                        var heure = 3600 * 1000;
                        var jour = 24 * heure;

                        if (etendue > 730 * jour)  return 'annee';       // > 2 ans
                        if (etendue > 180 * jour)  return 'mois';        // > 6 mois
                        if (etendue > 31 * jour)   return 'semaine';     // > 31 jours
                        if (etendue >= 5 * jour)   return 'jour';        // 5 à 31 jours
                        if (etendue >= 24 * heure) return '6h';          // 24 h à 5 jours
                        if (etendue > 15 * heure)  return '2h';          // 15 à 24 h
                        if (etendue >= 5 * heure)  return 'heure';       // 5 à 15 h
                        if (etendue >= 2 * heure)  return '30min';       // 2 à 5 h

                        return '10min';                                  // < 2 h
                }

                //Nombre cible de repères de l'axe X pour une granularité et une étendue
                //visible données : ECharts en déduit le pas « beau » des graduations
                function nombreReperes(granularite, etendue) {

                        var heure = 3600 * 1000;
                        var jour = 24 * heure;

                        var pas = 10 * 60 * 1000;               //10 minutes

                        if (granularite === '30min')   pas = 30 * 60 * 1000;
                        if (granularite === 'heure')   pas = heure;
                        if (granularite === '2h')      pas = 2 * heure;
                        if (granularite === '6h')      pas = 6 * heure;
                        if (granularite === 'jour')    pas = jour;
                        if (granularite === 'semaine') pas = 7 * jour;
                        if (granularite === 'mois')    pas = 30 * jour;
                        if (granularite === 'annee')   pas = 365 * jour;

                        return Math.max(2, Math.min(60, Math.floor(etendue / pas)));
                }

                //Formate l'étiquette de l'axe X en français selon la granularité des repères :
                //année « 2026 », mois « nov. 2025 », semaine « lun. 10 nov. », jour « 10 nov. »
                //(jour qui suit le 0:00), 6 h « 10 nov. 6 h », et heure seule « 12:00 » sans date
                //pour les étendues inférieures à 24 h
                function formaterAxeTemps(timestamp) {

                        var date = new Date(timestamp);
                        var granularite = choisirGranularite(Etendue_visible);

                        var hh = ('0' + date.getHours()).slice(-2);
                        var mm = ('0' + date.getMinutes()).slice(-2);

                        if (granularite === 'annee')   return '' + date.getFullYear();
                        if (granularite === 'mois')    return Mois_courts[date.getMonth()] + ' ' + date.getFullYear();
                        if (granularite === 'semaine') return Jours_courts[date.getDay()] + ' ' + date.getDate() + ' ' + Mois_courts[date.getMonth()];
                        if (granularite === 'jour')    return date.getDate() + ' ' + Mois_courts[date.getMonth()];
                        if (granularite === '6h')      return date.getDate() + ' ' + Mois_courts[date.getMonth()] + ' ' + date.getHours() + ' h';

                        //Étendue < 24 h : heure et minute seules, sans la date (« 12:00 »)
                        return hh + ':' + mm;
                }

                //Compresse les paliers d'une série tout ou rien : les relevés consécutifs de
                //même valeur sont regroupés (premier et dernier relevé de chaque palier
                //conservés). Les paliers restent ainsi parfaits, sans échantillonnage
                //qui les transformerait en pics sur le panneau « Puissance »
                function compresserPaliers(donnees_serie) {

                        var compressee = [];
                        var i = 0;

                        for (i; i < donnees_serie.length; i += 1) {

                                var garder =    (i === 0)
                                                ||      (i === donnees_serie.length - 1)
                                                ||      (donnees_serie[i][1] !== donnees_serie[i - 1][1])
                                                ||      ((i + 1 < donnees_serie.length) && (donnees_serie[i + 1][1] !== donnees_serie[i][1]));

                                if (garder) {
                                        compressee.push(donnees_serie[i]);
                                }
                        }

                        return compressee;
                }

                // Données brutes des séries tout ou rien compressées par paliers
                var Donnees_20_21_paliers = compresserPaliers(Donnees_20_21);
                var Donnees_22_paliers = compresserPaliers(Donnees_22);

                // Description des séries : nom, couleur, colonne de la valeur dans les relevés
                // bruts « Donnees » (pour le tooltip, l'index 0 étant le timestamp) et dimension
                // du dataset pour les séries continues. Les séries tout ou rien (paliers) lisent
                // leurs données propres, compressées par paliers.
                var Description_series = [
                        {       nom: 'Consigne ECS',                         couleur: '#0072e8', colonne: 2,      dimension: 'consigne_ecs' },
                        {       nom: 'T°C ECS',                              couleur: '#5aa9ff', colonne: 8,      dimension: 't_ecs' },
                        {       nom: 'Consigne ambiante',             couleur: '#c73bff', colonne: 1,      dimension: 'consigne_ambiante' },
                        {       nom: 'T°C ambiante réelle',           couleur: '#ff6fd0', colonne: 5,      dimension: 't_ambiante' },
                        {       nom: 'Consigne PAC',                         couleur: '#ffb700', colonne: 3,      dimension: 'consigne_pac' },
                        {       nom: 'T°C départ eau',                    couleur: '#ff2121', colonne: 6,      dimension: 't_depart' },
                        {       nom: 'T°C retour eau',                    couleur: '#00c853', colonne: 7,      dimension: 't_retour' },
                        {       nom: 'T°C Extérieure',                    couleur: '#00c2d6', colonne: 4,      dimension: 't_exterieure' },
                        {       nom: 'Modulation compresseur',  couleur: '#a8a8a8', colonne: 9,      dimension: 'modulation',         puissance: true },
                        {       nom: 'Résistance électrique PAC',   couleur: '#ff4d00', colonne: 10,        puissance: true, paliers: true },
                        {       nom: 'Résistance électrique ECS',   couleur: '#4d5dff', colonne: 11,        puissance: true, paliers: true }
                ];

                // Données des séries tout ou rien, compressées par paliers
                var Donnees_paliers = {
                        'Résistance électrique PAC': Donnees_20_21_paliers,
                        'Résistance électrique ECS': Donnees_22_paliers
                };

                //Construction du graphe : fonction RECONSTRUISIBLE, appelée au
                //chargement de la page puis à CHAQUE bascule du thème ☀/🌙
                //(impression papier en thème clair) : l'instance est détruite et recréée
                //avec le thème en vigueur (echarts.initPac, ECharts_Commun.js)
                function construireGraphe() {
                        if (graphe) {
                                graphe.dispose();
                                graphe = null;
                        }
                        graphe = window.echarts.initPac(document.getElementById('Graphe_Temperatures'));

                        var options = {

                                // Jeu de données partagé : les relevés bruts alimentent les 9 séries
                                // continues sans recopie (chaque série y pointe sa colonne par « encode »)
                                dataset: {
                                        dimensions: [ 'date',
                                                        'consigne_ambiante',
                                                        'consigne_ecs',
                                                        'consigne_pac',
                                                        't_exterieure',
                                                        't_ambiante',
                                                        't_depart',
                                                        't_retour',
                                                        't_ecs',
                                                        'modulation'],
                                        source: Donnees
                                },

                                title: {
                                        text: 'Tendances sur la période sélectionnée',
                                        left: 'center',
                                        textStyle: {
                                                fontSize: 16,
                                                fontWeight: 'bold'
                                        }   //Couleur du titre : thème ECharts (visible sur les deux fonds)
                                },

                                animation: false,                            //Données volumineuses : pas d'animation pour garder le tracé fluide

                                //Deux panneaux superposés : températures
                                //en haut (≈ 55 %), puissance en bas (≈ 20 %)
                                grid: [{
                                        left: 70,
                                        right: 70,
                                        top: 80,
                                        height: '56%'                    //Panneau des températures : agrandi au profit de l'écart avec le panneau puissance
                                }, {
                                        left: 70,
                                        right: 70,
                                        top: '74%',                       //Panneau de la puissance : resserré sous le panneau des températures
                                        height: '20%'
                                }],

                                // Zoom à la souris en traçant un rectangle + réinitialisation.
                                // Le zoom molette / glisser reste
                                // actif par ailleurs (dataZoom « inside »)
                                toolbox: {
                                        show: true,
                                        right: 20,
                                        top: 5,
                                        itemSize: 17,
                                        // La couleur des icônes vient du thème ECharts
                                        // (ECharts_Commun.js) : sombre ou clair selon la page
                                        feature: {
                                                dataZoom: {
                                                        xAxisIndex: [0, 1],
                                                        yAxisIndex: false,                     //Seul l'axe du temps est zoomé (sans cette précision, ECharts zoome aussi l'axe vertical), la sélection s'applique donc sur toute la hauteur du graphe
                                                        title: { zoom: 'Zoom', back: 'Dézoomer' },
                                                        //Rectangle tracé à la souris : ECharts
                                                        //lit cette couleur sur la FEATURE (pas dans le thème dataZoom) —
                                                        //elle est évaluée à CHAQUE construction du graphe, donc selon le
                                                        //thème en vigueur, et rafraîchie à chaque bascule ☀/🌙
                                                        brushStyle: { color: (window.themePacActif() === 'pac-clair')
                                                                ? 'rgba(30, 136, 229, 0.45)'      //Bleu appuyé : visible sur fond clair (impression papier)
                                                                : 'rgba(66, 165, 245, 0.30)' }    //Bleu doux : rendu habituel sur fond sombre
                                                },
                                                restore: {
                                                        title: 'Réinitialiser le zoom'
                                                }
                                        }
                                },

                                //Zoom avec la molette / le glisser dans le graphe + curseur
                                //de navigation sous le graphe (remplace le « navigator »)
                                // « weakFilter » : seuls les points hors fenêtre sont filtrés, les segments
                                // qui touchent la fenêtre sont conservés (les paliers qui s'étendent avant et
                                // après la fenêtre restent tracés) et l'échantillonnage se recalcule à chaque zoom
                                dataZoom: [{
                                        type: 'inside',
                                        id: 'zoom_interieur',                  //Identifiant pour repérer ce composant dans le lot des événements « dataZoom »
                                        xAxisIndex: [0, 1],
                                        filterMode: 'weakFilter'
                                }, {
                                        type: 'slider',
                                        id: 'zoom_curseur',                    //Identifiant pour repérer ce composant dans le lot des événements « dataZoom »
                                        xAxisIndex: [0, 1],
                                        filterMode: 'weakFilter',
                                        bottom: 5,
                                        height: 25
                                }],   //Bordures, poignées et texte du curseur : couleurs du thème ECharts

                                //La ligne de visée est commune aux deux panneaux ; sa couleur vient du thème ECharts
                                axisPointer: {
                                        link: [{ xAxisIndex: 'all' }]
                                },

                                legend: {
                                        type: 'scroll',                       //Beaucoup de séries : légende défilante
                                        // top 50 : la légende est descendue sous les icônes du toolbox
                                        // (top 5 + itemSize 17) pour ne pas chevaucher le texte affiché
                                        // au survol des boutons (zoom / réinitialiser / retour au menu),
                                        // qui apparaît en dessous des icônes jusqu'à ~y=50 ; le panneau
                                        // des températures commence à top 80, la légende reste au-dessus
                                        top: 50,
                                        left: 'center',
                                        itemGap: 15,
                                        itemWidth: 30,                         //Pavé allongé (comme un trait) de la couleur de la courbe
                                        itemHeight: 3,
                                        selected: Legend_selection,           //Sélection conservée d'une reconstruction à l'autre (bascule de thème) ; la couleur des entrées désélectionnées vient du thème ECharts
                                },

                                tooltip: {
                                        trigger: 'axis',
                                        axisPointer: { type: 'line' },
                                        confine: true,                         //Maintient le tooltip dans les limites de l'écran
                                        extraCssText: 'box-shadow: 4px 4px 8px rgba(0,0,0,0.5); border-radius: 4px; width: 245px;',      //Largeur fixe calibrée sur la ligne la plus longue (Résistance électrique ECS : 100,0 %) : nom ~153 px + écart 16 px + valeur ~44 px + marges internes ~32 px. La largeur ne change pas lors du déplacement du curseur
                                        formatter: function (parametres) {     //Personnalisation du tooltip (reprise du tooltip Highcharts d'origine)

                                                /*
                                                Le tooltip se base sur le relevé brut le plus proche du curseur : toutes les
                                                courbes visibles y sont donc toujours affichées, quelle que soit la position
                                                du curseur (l'échantillonnage des courbes ne décale pas la lecture).
                                                Les courbes désactivées par la légende ne sont pas affichées : seul le
                                                relevé est lu, puis chaque série est écrite selon son état dans la légende.
                                                */
                                                var index = chercherIndexProche(parametres[0].axisValue);

                                                if (index < 0) return '';

                                                var releve = Donnees[index];
                                                var selection = Legend_selection;
                                                var affichables = Description_series.filter(function (serie) {
                                                        return selection[serie.nom] !== false;      //Une série absente de la sélection de la légende est affichée
                                                });

                                                // Définition de la variable qui calcule et écrit la différence de température entre départ et retour (uniquement si les 2 courbes sont affichées par l'utilisateur)
                                                var depart_eau = null;
                                                var retour_eau = null;

                                                affichables.forEach(function (serie) {
                                                        if (serie.nom == "T°C départ eau") depart_eau = serie.colonne;
                                                        if (serie.nom == "T°C retour eau") retour_eau = serie.colonne;
                                                });

                                                var dif_depart_retour = 'NA';

                                                if ((depart_eau !== null) && (retour_eau !== null)) {
                                                        dif_depart_retour = '<div class="Tooltip_Difference">' + '<em>T départ - T retour : ' + (releve[depart_eau] - releve[retour_eau]).toFixed(1) + ' °C</em></div>';
                                                };

                                                // Définition des 2 premières lignes à écrire (date en gras puis heure)
                                                var ligne_a_ecrire = '<b>' + formaterDateComplete(releve[0]) + '</b><br>' + formaterHeure(releve[0]);

                                                // Ajout d'un espace
                                                ligne_a_ecrire += '<div><br></div>';

                                                // Boucle sur chaque série affichée pour écrire nom et valeur (même ordre que les courbes)
                                                affichables.forEach(function (serie) {

                                                        // Définition des suffixes (unités) à afficher pour les séries du panneau « Puissance » (|| signifie ou)
                                                        var suffixe = (serie.puissance ? ' %' : ' °C');

                                                        // Ouverture de la ligne de la série : le nom à gauche et la valeur à droite sur une seule ligne (flexbox)
                                                        ligne_a_ecrire += '<div class="Tooltip_Ligne">';

                                                        // Affichage du nom de la série, composant de gauche de la ligne, dans sa couleur
                                                        // en gras pour les séries « Consigne ECS » et « Consigne ambiante » (|| signifie ou)
                                                        if (            (serie.nom == 'Consigne ECS')
                                                                ||      (serie.nom == 'Consigne ambiante')) {
                                                                ligne_a_ecrire += '<span class="Tooltip_Nom_Serie" style="color:' + serie.couleur + '">' + '<b>' + serie.nom + ' :</b></span>';
                                                        } else {
                                                                ligne_a_ecrire += '<span class="Tooltip_Nom_Serie" style="color:' + serie.couleur + '">' + serie.nom + ' :</span>';
                                                        };

                                                        // Affichage de la valeur de la série et du suffixe précédent, composant de droite de la ligne, dans la couleur de la série
                                                        // en gras pour les séries « Consigne ECS » et « Consigne ambiante » (|| signifie ou)
                                                        if (            (serie.nom == 'Consigne ECS')
                                                                ||      (serie.nom == 'Consigne ambiante')) {
                                                                ligne_a_ecrire += '<span class="Tooltip_Valeur_Serie" style="color:' + serie.couleur + '">' + '<b>' + releve[serie.colonne].toFixed(1) + suffixe + '</b></span>';
                                                        } else {
                                                                ligne_a_ecrire += '<span class="Tooltip_Valeur_Serie" style="color:' + serie.couleur + '">' + releve[serie.colonne].toFixed(1) + suffixe + '</span>';
                                                        };

                                                        // Fermeture de la ligne de la série
                                                        ligne_a_ecrire += '</div>';

                                                        // Ajout d'un espace après les séries mentionnées dans le if (|| signifie ou)
                                                        if (            (serie.nom == 'T°C ECS')
                                                                ||      (serie.nom == 'T°C ambiante réelle')
                                                                ||      (serie.nom == 'Modulation compresseur')) {
                                                                ligne_a_ecrire += '<div><br></div>';
                                                        };

                                                        // Affichage de la différence de température calculée plus haut uniquement si les courbes « T°C départ eau » ET « T°C retour eau » sont affichées
                                                        // Si elles ne sont pas affichées, la variable « dif_depart_retour » vaut « NA » (voir plus haut)
                                                        // (&& signifie et)
                                                        if (            (serie.nom == 'T°C retour eau')
                                                                && (depart_eau !== null)
                                                                && (retour_eau !== null)) {
                                                                ligne_a_ecrire += dif_depart_retour + '<div><br></div>';
                                                        };

                                                        // Affichage de la ligne de séparation horizontale après la série « T°C Extérieure »
                                                        if (serie.nom == 'T°C Extérieure') {
                                                                ligne_a_ecrire += '<div class="Tooltip_Separation">' + '<hr>' + '</div>';
                                                        };
                                                });

                                                return ligne_a_ecrire;
                                        }
                                },

                                xAxis: [{
                                        type: 'time',
                                        gridIndex: 0,
                                        axisLine: { onZero: false },        //La ligne d'axe reste au bord du panneau et ne descend pas sur la valeur 0
                                        axisLabel: {
                                                formatter: formaterAxeTemps,
                                                hideOverlap: true                 //Évite le chevauchement des étiquettes de dates
                                        },
                                        splitLine: { show: false }
                                }, {
                                        type: 'time',
                                        gridIndex: 1,
                                        axisLine: { onZero: false },        //La ligne d'axe reste au bord du panneau et ne descend pas sur la valeur 0
                                        axisLabel: {
                                                formatter: formaterAxeTemps,
                                                hideOverlap: true
                                        },
                                        splitLine: { show: false }
                                }],

                                yAxis: [{
                                        gridIndex: 0,
                                        name: 'Températures',                     //Titre de l'axe, écrit à la verticale le long de l'axe des valeurs
                                        nameLocation: 'middle',
                                        nameRotate: 90,
                                        nameGap: 40,
                                        nameTextStyle: { fontSize: 13 },   //Couleur du titre de l'axe : thème ECharts
                                        max: 61,                                   //Valeur maximale en Y du 1er graphe
                                        axisLine: { onZero: false },        //La ligne d'axe reste au bord du panneau et ne descend pas sur la valeur 0
                                        min: 0,                                        //Valeur minimale fixe : le zoom ne redimensionne pas l'axe des températures (zoom horizontal uniquement)
                                        axisLabel: {
                                                formatter: '{value} °C'
                                        },
                                        splitLine: { show: true }   //Couleur des filets : thème ECharts
                                }, {
                                        gridIndex: 1,
                                        name: 'Puissance',                         //Titre de l'axe, écrit à la verticale le long de l'axe des valeurs
                                        nameLocation: 'middle',
                                        nameRotate: 90,
                                        nameGap: 40,
                                        nameTextStyle: { fontSize: 13 },   //Couleur du titre de l'axe : thème ECharts
                                        max: 101,                                  //Valeur maximale en Y du 2ème graphe
                                        min: 0,
                                        axisLine: { onZero: false },        //La ligne d'axe reste au bord du panneau et ne descend pas sur la valeur 0
                                        axisLabel: {
                                                formatter: '{value} %'
                                        },
                                        splitLine: { show: true }   //Couleur des filets : thème ECharts
                                }],

                                // Les séries sont décrites par « Description_series » : nom, couleur,
                                // source des données (dataset partagé ou paliers), panneau et tracé
                                series: Description_series.map(function (serie) {

                                        var options_serie = {
                                                type: 'line',
                                                name: serie.nom,
                                                color: serie.couleur,
                                                showSymbol: false,                    //Pas de marqueur sur chaque point (comme « marker.enabled = false »)
                                                symbol: 'none',
                                                sampling: 'lttb',                    //Regroupage des données lorsqu'il y a beaucoup de points
                                                connectNulls: false                  //Espace entre 2 points à partir duquel on ne relie pas les points (en X)
                                        };

                                        // Séries continues : lecture directe des relevés bruts dans le dataset partagé
                                        // (colonne de la date en X, colonne de la mesure en Y)
                                        if (!serie.paliers) {
                                                options_serie.datasetIndex = 0;
                                                options_serie.encode = { x: 'date', y: serie.dimension };
                                        } else {
                                                options_serie.data = Donnees_paliers[serie.nom];
                                        };

                                        // Afficher la série dans le panneau du bas (axes X et Y du 2ème panneau)
                                        if (serie.puissance) {
                                                options_serie.xAxisIndex = 1;
                                                options_serie.yAxisIndex = 1;
                                        }

                                        // Courbes tout ou rien : tracées en escalier avec surface colorée
                                        // (sans échantillonnage : les paliers compressés gardent des marches parfaites)
                                        if (serie.paliers) {
                                                options_serie.step = 'end';
                                                options_serie.areaStyle = { opacity: 0.35 };
                                                options_serie.sampling = undefined;
                                        }

                                        return options_serie;
                                })
                        };

                        // Icônes de la légende : un simple trait dans la couleur de chaque courbe, sans point.
                        // La couleur est fournie explicitement : quand les items de « legend.data » sont des objets,
                        // ECharts ne rattache pas seul le style de la série à l'icône
                        options.legend.data = Description_series.map(function (serie) {
                                return {
                                        name: serie.nom,
                                        icon: 'roundRect',                     //Pavé rempli (fill) : la couleur apparaît de façon fiable, contrairement au trait en contour (stroke)
                                        itemStyle: { color: serie.couleur },
                                        lineStyle: { color: serie.couleur, width: 2 }
                                };
                        });

                        graphe.setOption(options);
                        majEtendueVisible();

                        // L'étendue visible est réactualisée à chaque déplacement du zoom
                        // (elle détermine la granularité et le format des repères de l'axe X)
                        graphe.on('dataZoom', majEtendueVisible);

                        //À la réinitialisation du zoom (bouton « Réinitialiser le zoom »), ECharts
                        //n'émet pas d'événement « dataZoom » mais « restore » : l'étendue visible
                        //est alors relue depuis l'option (remise à 0-100 % des données)
                        graphe.on('restore', function () { majEtendueVisible(); });

                        // L'état de sélection de la légende est mis en cache à chaque clic sur une entrée
                        graphe.on('legendselectchanged', function (parametres) {
                                Legend_selection = (parametres.selected || {});
                        });
                }

                //Construction initiale une fois le document prêt
                document.addEventListener('DOMContentLoaded', construireGraphe);

                //Bascule du thème ☀/🌙 : le graphe est RECONSTRUIT avec
                //le nouveau thème, la sélection de la légende est conservée
                document.addEventListener('pac-theme-change', construireGraphe);

                //Redimensionnement du graphe quand la fenêtre change de taille
                window.addEventListener('resize', function () {
                        if (graphe) {
                                graphe.resize();
                                majEtendueVisible();
                        }
                });

                //Redimensionnement une fois la page entièrement chargée : la taille du conteneur est alors définitive
                //si un fichier de style a tardé à être appliqué au moment de la création du graphe
                window.addEventListener('load', function () {
                        if (graphe) {              //Sécurité : le graphe doit être construit avant de pouvoir être redimensionné
                                graphe.resize();
                                majEtendueVisible();
                        }
                });
        </script>
    </head>

    <body>

        <!-- En-tête commun : marque PAC, onglets (onglet Graphe historique
             actif), thème -->
        <?php echo enteteCommun('Graphe historique') ?>

        <!-- Affichage du graphe dans une div qui prend toute la taille de l'écran et qui le centre.
             Aucun bouton de navigation dans la barre d'outils ECharts : l'onglet
             « Graphe historique » de l'en-tête commun ramène à sa page de paramétrage -->

        <div class="Flex_Centrage_HV">

                <div class="Conteneur_Graphe">

                        <div id="Graphe_Temperatures"></div>

                </div>

        </div>

    </body>

</html>
