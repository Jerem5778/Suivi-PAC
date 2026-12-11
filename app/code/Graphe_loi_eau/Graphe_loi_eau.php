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
 *  Graphe_loi_eau.php - Affichage du graphique de la loi d'eau
 *
 *  Ce script génère un graphique (Apache ECharts) affichant la loi d'eau, c'est-à-dire
 *  la relation entre la température extérieure et la température de départ d'eau.
 *
 *  Fonctionnalités :
 *  - Affichage d'un nuage de points (température extérieure vs température de départ)
 *    avec la droite du besoin de la maison, prolongée d'un bord à l'autre du graphique
 *  - Affichage de la courbe de la loi d'eau réglée dans la PAC (réglages en cours,
 *    lignes 720 / 721), de la courbe de la loi d'eau théorique (coefficients
 *    exacts du calcul, la plus proche possible de la droite du besoin) et de la
 *    courbe de la loi d'eau recommandée (coefficients conseillés, exacts arrondis
 *    aux pas de réglage de la PAC) - équation de la courbe de chauffage du RVS21,
 *    reconstruite depuis son manuel Siemens. Les courbes sont tracées en ligne
 *    continue sur toute la largeur du graphique ($T_ext_graphe_mini à $T_ext_graphe_maxi).
 *    La courbe recommandée et les réglages conseillés ne sont affichés
 *    que si les paramètres ACTUELS de la PAC (derniers réglages en base, Pente et
 *    Translation) DIVERGENT des coefficients conseillés ; conformes, un message
 *    l'affirme dans le panneau d'analyse et la courbe verte disparaît du graphe
 *  - Analyse GLOBALE UNIQUE : quel que soit le nombre de réglages
 *    détectés sur la période, un seul nuage de points, une seule droite du
 *    besoin, une seule courbe théorique, une seule courbe recommandée, un seul
 *    jeu de paramètres théoriques et un seul jeu de paramètres conseillés —
 *    une seule courbe « loi d'eau réglée », celle des réglages ACTUELS de la
 *    PAC : aucune recherche de réglages n'est menée sur la période
 *  - Affichage des paramètres actuels de la PAC (derniers réglages en base)
 *    et d'une bannière bien visible de conformité ou de divergence
 *    à côté d'eux, puis d'un TABLEAU comparatif des réglages :
 *    une ligne par paramètre (Pente ligne 720, Translation ligne 721), une
 *    colonne par jeu de paramètres — actuels, théoriques (coefficients exacts,
 *    en orange comme la courbe théorique) et conseillés (arrondis aux pas de
 *    réglage de la PAC, en vert, cases vides si conformes aux actuels) — et
 *    de l'équation de la loi d'eau
 *    telle qu'elle est écrite dans Loi_Eau_Equation.php : libellés en style
 *    normal, valeurs Pente et Translation mises en valeur (gras, couleur de
 *    la section) ; le rappel de la période analysée est affiché dans le panneau
 *  - Mise en page : graphique sur les 2/3 de la largeur, analyse sur le tiers droit
 *  - Tooltip personnalisé : une ligne verticale matérialise l'abscisse
 *    de la souris comme sur le graphe historique, et le tooltip affiche, pour
 *    cette température extérieure, la température de départ de chaque courbe
 *    visible (loi réglée, loi théorique, loi recommandée, droite du besoin).
 *    Le nuage de points n'y figure pas : les coordonnées des relevés individuels
 *    ne sont plus affichées. Une série invisible d'aide, hors légende, traverse
 *    le graphe (un point tous les 0,5 °C) : le curseur suit la souris en continu
 *    et il reste toujours une cible de survol quand la légende masque tout.
 *    L'évaluateur de l'équation est compilé UNE SEULE FOIS au chargement de la
 *    page : le survol reste fluide (une recompilation à chaque calcul saccadait
 *    le graphe)
 *
 *  Couleurs : nuage du besoin en gris clair, droite du besoin (moyenne des
 *  relevés) en jaune, loi d'eau réglée en bleu (réglages ACTUELS de la PAC),
 *  loi d'eau recommandée en vert (couleur des valeurs conseillées
 *  du panneau), loi d'eau théorique en orange.
 *
 *  Documentation complète : documentation/Loi_Eau.md
 * =====================================================================
 */

        // Récupération des zones de saisie dans les variables

        // Récupération des zones de saisie dans les variables — seule la PÉRIODE
        // transite par le formulaire : les filtres du nuage de points vivent dans
        // la recette ACTIVE (page dédiée Filtres_Loi_Eau.php,
        // désignée par l'utilisateur : c'est toujours elle qui s'ouvre)
        // Période saisie : dates de début ET de fin, durée libre dans le respect
        // des dates disponibles en base (bornage appliqué dans Donnees_loi_eau.php)
        $Date_Debut_Loieau_formulaire   = $_POST["Date_Debut_Loieau"];
        $Date_Fin_Loieau_formulaire     = $_POST["Date_Fin_Loieau"];

        // Journalisation de la sollicitation : chaque affichage du
        // graphe loi d'eau est tracé dans le journal mensuel, avec la période
        // demandée. journaliser() lit le sous-répertoire Journal du stockage
        // des données via ConfigurationUtils.php. Fonction partagée : include de
        // JournalUtils.php
        include_once __DIR__ . '/../Utils/JournalUtils.php';

        // Validation serveur des deux dates saisies : format
        // « Y-m-d » strict et ordre début ≤ fin — toute anomalie est refusée,
        // journalisée en ERREUR et le graphe n'est pas généré
        $Date_Debut_Loieau = DateTime::createFromFormat('Y-m-d', $Date_Debut_Loieau_formulaire, new DateTimeZone('Europe/Paris'));
        $Erreurs_debut = DateTime::getLastErrors();
        $Date_Fin_Loieau   = DateTime::createFromFormat('Y-m-d', $Date_Fin_Loieau_formulaire, new DateTimeZone('Europe/Paris'));
        $Erreurs_fin = DateTime::getLastErrors();

        // getLastErrors() renvoie FALSE en PHP 8 quand la date est valide (aucune
        // erreur) : false est donc l'absence d'erreur, seul un TABLEAU non vide
        // compte des avertissements ou des erreurs
        $Periode_valide = (     $Date_Debut_Loieau !== false
                            && $Date_Fin_Loieau !== false
                            && ($Erreurs_debut === false || (!$Erreurs_debut['warning_count'] && !$Erreurs_debut['error_count']))
                            && ($Erreurs_fin === false || (!$Erreurs_fin['warning_count'] && !$Erreurs_fin['error_count']))
                            && $Date_Debut_Loieau <= $Date_Fin_Loieau );

        if (!$Periode_valide):
              journaliser('Période loi d\'eau invalide : début « '
                  . htmlspecialchars($Date_Debut_Loieau_formulaire) . ' », fin « '
                  . htmlspecialchars($Date_Fin_Loieau_formulaire)
                  . ' » (dates attendues au format AAAA-MM-JJ, début avant ou égal à la fin)', 'ERREUR');
              echo 'Période invalide : la date de début doit précéder ou égaler la date de fin (format AAAA-MM-JJ). Consultez le journal de l\'application.';
              exit;
        endif;

        // Formatage des bornes de période au format attendu (2022-10-19 17:34:27) :
        // la période est bornée au jour (début à 0 h, fin à 23 h 59 min 59 s)
        $Date_Debut_Loieau -> setTime(0, 0, 0);
        $Date_Fin_Loieau   -> setTime(23, 59, 59);

        $Date_Debut_Loieau_string = date_format($Date_Debut_Loieau, 'Y-m-d H:i:s');
        $Date_Fin_Loieau_string   = date_format($Date_Fin_Loieau, 'Y-m-d H:i:s');

        journaliser('Sollicitation du graphe loi d\'eau : du ' . $Date_Debut_Loieau_string
            . ' au ' . $Date_Fin_Loieau_string);

        include_once __DIR__ . '/../Variables/Variables_Graphes.php';
        include_once __DIR__ . '/Donnees_loi_eau.php';

        // Paramètres transmis au navigateur pour le TOOLTIP du graphe :
        // une seule analyse GLOBALE (loi réglée actuelle, loi théorique, loi
        // recommandée, droite du besoin) — le tooltip affiche, pour la
        // température extérieure sous la souris, la température de départ de
        // chaque courbe, calculée en JavaScript depuis ces coefficients, sans
        // recharger la page.
        $Parametres_calcul = array(  'consigne'                  => $Analyse_loi_eau['consigne'],
                                     'pente_theorique'           => $Analyse_loi_eau['pente_exacte'],
                                     'translation_theorique'     => $Analyse_loi_eau['translation_exacte'],
                                     'pente_conseillee'          => $Analyse_loi_eau['pente_conseillee'],
                                     'translation_conseillee'    => $Analyse_loi_eau['translation_conseillee'],
                                     'conforme_recommandation'   => $Analyse_loi_eau['conforme_recommandation'],
                                     'pente_besoin'              => ($Analyse_loi_eau['reg_besoin'] !== null ? $Analyse_loi_eau['reg_besoin']['pente'] : null),
                                     'ordonnee_besoin'           => ($Analyse_loi_eau['reg_besoin'] !== null ? $Analyse_loi_eau['reg_besoin']['ordonnee'] : null),
                                     'pente_reglee'              => $Analyse_loi_eau['pente_reglee'],
                                     'translation_reglee'        => $Analyse_loi_eau['translation_reglee'] );

        // Trace DEBUG : données prêtes à être envoyées au navigateur
        journaliser('Graphe loi d\'eau : une analyse globale unique transmise au navigateur pour le tooltip', 'DEBUG');

?>

<html>

    <head>

        <title>Loi d'eau</title>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo($Version_cache) ?>" type="text/css" media="screen" />

        <!-- Styles de la page loi d'eau : graphique sur les 2/3 de la largeur,
             panneau d'analyse sur le tiers droit (l'un à côté de l'autre, sans défilement).
             Ils sont centralisés dans le fichier app/styles/Graphe_loi_eau_style.css -->
        <link rel="stylesheet" href="/app/styles/Graphe_loi_eau_style.css<?php echo($Version_cache) ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php include_once __DIR__ . '/../Utils/NavigationUtils.php'; echo baliseScriptTheme() ?>

        <script type="text/javascript" src= "<?php echo($Echarts.$Version_cache) ?>" ></script>
        <!-- Thème ECharts commun à tous les graphes de l'application (palette, fond sombre, tooltips) -->
        <script type="text/javascript" src="/app/scripts/ECharts_Commun.js<?php echo($Version_cache) ?>"></script>

        <!-- Graphique loi d'eau (Apache ECharts) -->
        <script type="text/javascript">

                //Le graphe vit hors de la fonction de construction : reconstruit à
                //chaque bascule du thème ☀/🌙 (impression papier en
                //thème clair), il doit rester accessible aux écouteurs de redimensionnement
                var graphe;

                //Construction du graphe : fonction RECONSTRUISIBLE, appelée au
                //chargement de la page puis à CHAQUE bascule du thème — l'instance est
                //détruite et recréée avec le thème en vigueur (echarts.initPac)
                function construireGraphe() {
                        if (graphe) {
                                graphe.dispose();
                                graphe = null;
                        }

                        // Rendu CANVAS : le rendu SVG crée un élément
                        // DOM PAR POINT du nuage — avec des dizaines de milliers de relevés, chaque
                        // déplacement du tooltip redessinerait tout le DOM et le curseur serait
                        // terriblement lent dès que le nuage est affiché. Le canvas repeint la
                        // scène en une passe, très rapide. Le rendu PAR LOTS (progressif),
                        // source de résidus au basculement de la légende, est
                        // désactivé sur le nuage (progressive: 0 ci-dessous).
                        graphe = window.echarts.initPac(document.getElementById('Graphe_loi_eau'), { renderer: 'canvas' });

                        // Séries construites côté serveur : le nuage de points, la
                        // droite du besoin, la loi réglée, la loi théorique et la loi recommandée
                        // sont UNIQUES, aucune recherche de réglages n'est menée sur la période
                        var series = [];

                        // État de sélection de la légende (nom de série -> sélectionnée ou
                        // non) : mis à jour uniquement à chaque clic sur une entrée de légende,
                        // pour éviter au tooltip de relire l'option complète du graphe à
                        // chaque mouvement de souris (même principe que le graphe historique)
                        var Legend_selection = {};

<?php   // Nuage du besoin : TOUS les relevés de la période, sans distinction de
        // réglage — gris clair, il passe derrière les courbes ?>
                        series.push({
                                name: 'Nuage de points',
                                type: 'scatter',
                                silent: true,
                                animation: false,                     //Comme les courbes : aucun effet d'apparition au basculement de la légende
                                progressive: 0,                        //Désactive le rendu par lots d'ECharts (seuil 3 000 points) : le nuage peut compter des dizaines de milliers de relevés, et ce rendu progressif fait réapparaître les points petit à petit à chaque basculement de la légende (l'impression de courbes décalées vient de ce tracé partiel en cours)
                                large: true,                           //Mode « large » d'ECharts, prévu pour les nuages massifs : dessin optimisé en une passe, le tooltip reste fluide ; la couleur du nuage est uniforme, rien à perdre
                                itemStyle: { color: '#b0b0b0', opacity: 0.75 },
                                symbolSize: 4,
                                data: <?php echo $Analyse_loi_eau['besoin_json'] ?>
                        });

                        // Droite de régression du besoin de la maison, UNIQUE, prolongée d'un bord à l'autre du graphique.
                        // Le tooltip se déclenche sur les courbes : leur survol n'a toutefois
                        // aucun effet visuel (emphasis désactivé) et elles ignorent la souris
                        // pour tout le reste
                        series.push({
                                name: 'Droite du besoin',
                                type: 'line',
                                showSymbol: false,
                                symbol: 'none',                        //Pas de marqueur : la légende de la courbe est un simple trait, sans point
                                animation: false,
                                emphasis: { disabled: true },          //Aucune mise en valeur au survol : le tooltip seul réagit à la souris
                                lineStyle: { width: 1.5, color: '#ffcc00' },   //Jaune : droite du besoin (moyenne des relevés)
                                // Origine du graphe à 20/20 : les axes d'origine (traits avec flèches, comme les axes d'un graphique) y sont tracés
                                markLine: {
                                        silent: true,
                                        symbol: ['none', 'arrow'],                          //Flèche au bout de l'axe, comme la mise en évidence des axes d'origine
                                        label: { show: false },
                                        lineStyle: { color: '#7a8691', width: 2 },   //Gris moyen : axes d'origine visibles sur les deux fonds
                                        data: [     { xAxis: 20, symbol: ['none', 'arrow'] },
                                                    { yAxis: 20, symbol: ['none', 'arrow'] }]
                                },
                                data: <?php echo $Analyse_loi_eau['droite_besoin_json'] ?>
                        });

<?php   // Courbe de la loi d'eau réglée dans la PAC : UNIQUE, calculée
        // depuis les réglages ACTUELS (lignes 720 / 721) — aucune recherche de
        // réglages n'est menée sur la période demandée ?>
<?php   if ($Analyse_loi_eau['pente_reglee'] !== null): ?>

                        // Courbe de chauffage calculée depuis les réglages actuels de la PAC (lignes 720 / 721)
                        series.push({
                                name: 'Loi d\'eau réglée dans la PAC',
                                type: 'line',
                                showSymbol: false,
                                symbol: 'none',                        //Pas de marqueur : la légende de la courbe est un simple trait, sans point
                                animation: false,
                                emphasis: { disabled: true },          //Aucune mise en valeur au survol : le tooltip seul réagit à la souris
                                lineStyle: { width: 1.5, color: '#0066ff' },
                                data: <?php echo $Analyse_loi_eau['courbe_reglee_json'] ?>
                        });
<?php   endif; ?>

<?php   if ($Analyse_loi_eau['pente_conseillee'] !== null && !$Analyse_loi_eau['conforme_recommandation']): ?>

                        // Courbe de chauffage UNIQUE calculée depuis les coefficients conseillés (exacts arrondis aux pas de réglage de la PAC).
                        // Masquée quand les réglages ACTUELS de la PAC (derniers en base) sont déjà les coefficients
                        // conseillés — un message de conformité l'affirme dans le panneau d'analyse, la courbe verte ne ferait que
                        // se superposer à la loi réglée ; masquée aussi quand aucun coefficient n'a pu être calculé
                        series.push({
                                name: 'Loi d\'eau recommandée',
                                type: 'line',
                                showSymbol: false,
                                symbol: 'none',                        //Pas de marqueur : la légende de la courbe est un simple trait, sans point
                                animation: false,
                                emphasis: { disabled: true },          //Aucune mise en valeur au survol : le tooltip seul réagit à la souris
                                lineStyle: { width: 2, color: '#7ed37e' },
                                data: <?php echo $Analyse_loi_eau['courbe_recommandee_json'] ?>
                        });
<?php   endif; ?>

                        // Courbe la plus proche de la droite du besoin : coefficients exacts du calcul, avant arrondi aux pas de réglage
                        series.push({
                                name: 'Loi d\'eau théorique',
                                type: 'line',
                                showSymbol: false,
                                symbol: 'none',                        //Pas de marqueur : la légende de la courbe est un simple trait, sans point
                                animation: false,
                                emphasis: { disabled: true },          //Aucune mise en valeur au survol : le tooltip seul réagit à la souris
                                lineStyle: { width: 1.5, color: '#ff8800' },
                                data: <?php echo $Analyse_loi_eau['courbe_theorique_json'] ?>
                        });


                        // Série invisible d'aide au tooltip : le tooltip d'axe d'ECharts se
                        // positionne sur le point de données le plus proche des séries visibles. Les
                        // séries réelles étant clairsemées (droite du besoin : 2 points, courbes : un
                        // point tous les 2 °C), le curseur ne pouvait se placer qu'aux abscisses de ces
                        // points, et la désélection de la dernière série la laissait affichée faute de
                        // cible de survol. Cette série traverse le graphe d'un point tous les 0,5 °C :
                        // le curseur suit ainsi la souris en continu, et il reste toujours une série
                        // survolable, même quand toutes les séries réelles sont désélectionnées.
                        var abscisses_curseur = [];
                        for (var T = <?php echo $T_ext_graphe_mini ?>; T <= <?php echo $T_ext_graphe_maxi ?>; T += 0.5) abscisses_curseur.push([T, 20]);
                        series.push({
                                name: 'Abscisses du curseur',
                                aide_curseur: true,                     //Repère interne : série exclue de la légende et du calcul du graphe
                                type: 'line',
                                showSymbol: false,
                                symbol: 'none',
                                animation: false,
                                emphasis: { disabled: true },           //Aucune mise en valeur au survol : le tooltip seul réagit à la souris
                                silent: false,                           //Série survolable : c'est la cible permanente du tooltip d'axe
                                lineStyle: { width: 0, opacity: 0 },    //Tracé invisible : la série ne se voit pas
                                data: abscisses_curseur
                        });

                        // Icônes de la légende : un simple trait pour chaque courbe (pas de point), un point pour le nuage.
                        // La couleur est fournie explicitement : quand les items de « legend.data » sont des objets,
                        // ECharts ne rattache pas seul le style de la série à l'icône
                        var legende_donnees = series.filter(function (serie) {
                                return !serie.aide_curseur;             //La série invisible d'aide au tooltip ne figure pas dans la légende
                        }).map(function (serie) {

                                var couleur = (serie.type === 'line' ? serie.lineStyle.color : serie.itemStyle.color);

                                return {
                                        name: serie.name,
                                        icon: (serie.type === 'line' ? 'roundRect' : 'circle'),    //Pavé rempli pour les courbes (fill), point pour le nuage
                                        itemStyle: { color: couleur },
                                        lineStyle: { color: couleur, width: 2 }
                                };
                        });

                        graphe.setOption({

                                title: {
                                        text: 'Droite de la loi d\'eau évaluée sur la dernière année',
                                        left: 'center',
                                        textStyle: {
                                                color: '#ececec',             //Titre bien visible sur le fond sombre de la page
                                                fontSize: 16,
                                                fontWeight: 'bold'
                                        }
                                },

                                // Zoom à la souris (rectangle) + réinitialisation (remplacement du « zoomType xy » de Highcharts)
                                toolbox: {
                                        show: true,
                                        right: 20,
                                        itemSize: 17,
                                        feature: {
                                                dataZoom: {
                                                        xAxisIndex: 'all',
                                                        yAxisIndex: 'all',
                                                        title: { zoom: 'Zoom', back: 'Dézoomer' },
                                                        //Rectangle tracé à la souris : ECharts
                                                        //lit cette couleur sur la FEATURE (pas dans le thème dataZoom) —
                                                        //elle est évaluée à CHAQUE construction du graphe, donc selon le
                                                        //thème en vigueur, et rafraîchie à chaque bascule ☀/🌙
                                                        brushStyle: { color: (window.themePacActif() === 'pac-clair')
                                                                ? 'rgba(30, 136, 229, 0.45)'      //Bleu appuyé : visible sur fond clair (impression papier)
                                                                : 'rgba(66, 165, 245, 0.30)' }    //Bleu doux : rendu habituel sur fond sombre
                                                },
                                                restore: { title: 'Réinitialiser le zoom' }
                                        }
                                        //Couleur des icônes : thème ECharts (ECharts_Commun.js), plus aucune valeur en dur
                                },

                                grid: {
                                        left: 50,                            //Marge gauche suffisante pour que le nom « T\u00b0C d\u00e9part » (placé à l'extérieur de l'axe et de ses étiquettes) ne soit pas rogné
                                        right: 30,                             //La légende flotte SUR la zone du graphe (comme la légende « floating » de Highcharts), elle ne réduit donc pas la largeur du graphe
                                        top: 55,
                                        bottom: 45,                            //Marge basse pour les étiquettes de l'axe X et le titre « T°C extérieure »
                                        containLabel: true
                                },

                                tooltip: {
                                        trigger: 'axis',                       //Tooltip déclenché par les courbes : elles couvrent toute la largeur, le tooltip suit la souris partout
                                        axisPointer: { type: 'line', snap: false },   //Ligne verticale visualisant l'abscisse du curseur, comme sur le graphe historique. snap: false = pas d'alignement sur les abscisses des points des séries visibles : la ligne suit la souris en continu (sinon elle se colle aux 2 seuls points de la droite du besoin quand elle est la seule série visible)
                                        confine: true,                          //Maintient le tooltip dans les limites de l'écran
                                        extraCssText: 'box-shadow: 4px 4px 8px rgba(0,0,0,0.5); border-radius: 4px; width: 235px;',      //Largeur fixe, comme sur le graphe historique, calibrée sur la ligne la plus longue (Loi d'eau recommandée : 60,0 °C ≈ 145 px de nom + 16 px d'écart + 45 px de valeur + ~29 px de marges internes). Le libellé complet « réglée dans la PAC » n'est affiché que dans la légende : dans le tooltip il aurait imposé un bloc de 311 px
                                        formatter: function (parametres) {      //Personnalisation du tooltip : ordonnées des courbes à l'abscisse de la souris

                                                // Abscisse de la souris (température extérieure) : suivie en continu le long de l'axe, sans alignement sur les points échantillonnés des courbes
                                                var T_ext = parametres[0].axisValue;

                                                // Corps du tooltip : une ligne par courbe visible, dans l'ordre du
                                                // panneau d'analyse — loi théorique, loi recommandée et
                                                // droite du besoin sont UNIQUES, seules les lois réglées sont
                                                // déclinées par réglage détecté
                                                var corps_tooltip = '';

                                                // Une ligne du tooltip : nom à gauche, valeur à droite (même mise en page que le graphe historique)
                                                function ajouterLigne(nom, valeur, couleur) {
                                                        if (valeur === null) return;    //Courbe non calculée (pas assez de données)
                                                        corps_tooltip += '<div class="Tooltip_Ligne">';
                                                        corps_tooltip += '<span class="Tooltip_Nom_Serie" style="color:' + couleur + '">' + nom + ' :</span>';
                                                        corps_tooltip += '<span class="Tooltip_Valeur_Serie" style="color:' + couleur + '">' + formater_temperature(valeur) + ' °C</span>';
                                                        corps_tooltip += '</div>';
                                                }

                                                // Loi d'eau réglée UNIQUE : celle des réglages ACTUELS de la PAC
                                                if (Legend_selection["Loi d'eau réglée dans la PAC"] !== false) {
                                                        ajouterLigne("Loi d'eau réglée", (Parametres_calcul.pente_reglee !== null
                                                                ? Temperature_depart_loi_eau_js(T_ext, Parametres_calcul.consigne, Parametres_calcul.pente_reglee, Parametres_calcul.translation_reglee)
                                                                : null), '#0066ff');
                                                }


                                                // Loi d'eau théorique UNIQUE
                                                if (Legend_selection["Loi d'eau théorique"] !== false) {
                                                        ajouterLigne("Loi d'eau théorique", (Parametres_calcul.pente_theorique !== null
                                                                ? Temperature_depart_loi_eau_js(T_ext, Parametres_calcul.consigne, Parametres_calcul.pente_theorique, Parametres_calcul.translation_theorique)
                                                                : null), '#ff8800');
                                                }

                                                // Loi d'eau recommandée UNIQUE — elle n'est pas
                                                // affichée quand les réglages actuels sont conformes à la recommandation
                                                if (Legend_selection["Loi d'eau recommandée"] !== false) {
                                                        ajouterLigne("Loi d'eau recommandée", (Parametres_calcul.pente_conseillee !== null && !Parametres_calcul.conforme_recommandation
                                                                ? Temperature_depart_loi_eau_js(T_ext, Parametres_calcul.consigne, Parametres_calcul.pente_conseillee, Parametres_calcul.translation_conseillee)
                                                                : null), '#7ed37e');
                                                }

                                                // Droite du besoin UNIQUE, jaune comme sur le graphe
                                                if (Legend_selection["Droite du besoin"] !== false) {
                                                        ajouterLigne("Droite du besoin", (Parametres_calcul.pente_besoin !== null
                                                                ? Parametres_calcul.pente_besoin * T_ext + Parametres_calcul.ordonnee_besoin
                                                                : null), '#ffcc00');
                                                }

                                                // En-tête du tooltip écrit seulement si des courbes sont visibles :
                                                // quand la légende a tout masqué, la série d'aide invisible reste survolée
                                                // mais le tooltip ne doit rien afficher
                                                if (corps_tooltip === '') return '';

                                                // En-tête du tooltip : même ligne flexible que les courbes, pour que
                                                // sa valeur s'aligne dans la même colonne de droite que les suivantes
                                                var entete = '<div class="Tooltip_Ligne">';
                                                entete += '<span class="Tooltip_Nom_Serie"><b>T°C extérieure :</b></span>';
                                                entete += '<span class="Tooltip_Valeur_Serie"><b>' + formater_temperature(T_ext) + ' °C</b></span>';
                                                entete += '</div><div><br></div>';

                                                return entete + corps_tooltip;
                                        }
                                },

                                xAxis: {
                                        type: 'value',
                                        name: 'T°C extérieure',                     //Titre de l'axe, écrit horizontalement le long de l'axe (centré dessous)
                                        nameLocation: 'middle',
                                        nameGap: 32,                              //Espace sous les étiquettes pour éviter tout chevauchement
                                        nameTextStyle: { fontSize: 13 },   //Couleur du titre de l'axe : thème ECharts (visible sur les deux fonds)
                                        axisLine: { onZero: false,                //La ligne d'axe reste au bord du graphe et ne descend pas sur la valeur 0
                                                    lineStyle: { color: 'rgba(187, 187, 187, 0.35)' } },      //Cadre du graphe discret : l'origine du graphe (20/20) est mise en valeur
                                        min: <?php echo $T_ext_graphe_mini ?>,    //Borne gauche du graphique : les courbes y démarrent
                                        max: <?php echo $T_ext_graphe_maxi ?>,    //Borne droite du graphique : les courbes y sont tracées jusqu'ici
                                        minInterval: 5,
                                        splitLine: {
                                                show: true,                            //Grille verticale légère, comme « gridLineWidth = 1 » d'origine
                                                lineStyle: { color: 'rgba(255,255,255,0.1)' }
                                        }
                                },

                                yAxis: {
                                        type: 'value',
                                        name: 'T°C départ',                         //Titre de l'axe, écrit à la verticale le long de l'axe des valeurs
                                        nameLocation: 'middle',
                                        nameRotate: 90,
                                        nameGap: 40,
                                        nameTextStyle: { fontSize: 13 },   //Couleur du titre de l'axe : thème ECharts (visible sur les deux fonds)
                                        axisLine: { onZero: false,                //La ligne d'axe reste au bord du graphe et ne descend pas sur la valeur 0
                                                    lineStyle: { color: 'rgba(187, 187, 187, 0.35)' } },      //Cadre du graphe discret : l'origine du graphe (20/20) est mise en valeur
                                        min: 10,                                   //La droite du besoin doit rester visible jusqu'à la borne droite du graphique
                                        minInterval: 5
                                },

                                legend: {
                                        data: legende_donnees,
                                        type: 'scroll',                           //Légende défilante : reste lisible avec beaucoup de configurations
                                        itemWidth: 30,                           //Pavé allongé (comme un trait) de la couleur de la courbe
                                        itemHeight: 3,
                                        orient: 'vertical',                        //Légende verticale, affichée en haut à droite SUR la zone du graphe, sans la réduire
                                        right: 15,
                                        top: 55,
                                        itemGap: 8,
                                        selected: Legend_selection,           //Sélection conservée d'une reconstruction à l'autre (bascule de thème)
                                        borderWidth: 1                        //Texte, entrées désélectionnées, panneau et bordure : couleurs du thème ECharts (ECharts_Commun.js)
                                },

                                series: series
                        });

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
                        }
                });
        </script>

        <!-- Équation et coefficients transmis au navigateur : évaluation de la loi
             d'eau en JavaScript pour le tooltip (température de départ de chaque
             courbe à la température extérieure sous la souris) -->
        <script type="text/javascript">

                var Equation_loi_eau = <?php echo json_encode($Equation_loi_eau) ?>;
                var Parametres_calcul = <?php echo json_encode($Parametres_calcul) ?>;

                // Évaluateur de l'équation COMPILÉ UNE SEULE FOIS au chargement de la
                // page : la construction par Function.apply() depuis une chaîne est
                // coûteuse, et l'appeler à chaque mouvement de souris du tooltip rendait
                // le graphe saccadé (retour utilisateur) — comme le cache maison du côté
                // PHP (obtenirEvaluateurExpressionMath()), la fonction est construite
                // ici une fois, puis simplement appelée avec les valeurs courantes
                var Evaluateur_loi_eau = (function () {

                        var variables_equation = ['temperature_exterieure', 'consigne_ambiance', 'pente', 'translation'];

                        // Les « ^ » de l'équation deviennent « ** » (puissance en JavaScript)
                        return Function.apply(null, variables_equation.concat(['return (' + Equation_loi_eau.replace(/\^/g, '**') + ');']));
                })();

                // Évaluation de l'équation pour un jeu de variables : simple appel de
                // l'évaluateur déjà compilé (aucune reconstruction de fonction)
                function evaluerEquationLoiEau(variables) {

                        return Evaluateur_loi_eau(variables.temperature_exterieure, variables.consigne_ambiance, variables.pente, variables.translation);
                }

                // Température de départ calculée par l'équation de la loi d'eau :
                // même équation et mêmes variables que la fonction PHP
                // Temperature_depart_loi_eau() du fichier Loi_Eau_Equation.php
                function Temperature_depart_loi_eau_js(temperature_exterieure, consigne_ambiance, pente, translation) {

                        var variables = {     'temperature_exterieure'      : temperature_exterieure,
                                                'consigne_ambiance'           : consigne_ambiance,
                                                'pente'                       : pente,
                                                'translation'                 : translation };

                        var resultat = evaluerEquationLoiEau(variables);

                        // Quand il fait plus chaud dehors que la consigne d'ambiance,
                        // la puissance d'un nombre négatif est indéfinie : l'équation
                        // est alors évaluée à la neutralité (température extérieure =
                        // consigne d'ambiance), où le terme de chauffage s'annule
                        if (!isFinite(resultat)) {
                                variables.temperature_exterieure = consigne_ambiance;
                                resultat = evaluerEquationLoiEau(variables);
                        }

                        return resultat;
                }

                // Formatage à la française : une décimale, virgule décimale
                function formater_temperature(valeur) {

                        return valeur.toFixed(1).replace('.', ',');
                }

        </script>
    </head>

    <body>

        <!-- En-tête commun : marque PAC, onglets (onglet Loi d'eau actif),
             thème -->
        <?php echo enteteCommun('Loi d\'eau') ?>

        <!-- Mise en page : graphique sur les 2/3 de la largeur, panneau d'analyse sur le tiers droit.
             Aucun bouton de navigation dans la barre d'outils ECharts : l'onglet
             « Loi d'eau » de l'en-tête commun ramène à sa page de paramétrage -->

        <div class="Conteneur_Loi_Eau">

                <div class="Colonne_Graphe_Loi_Eau">

                        <div id="Graphe_loi_eau"></div>

                </div>

                <!-- Panneau d'analyse : équation du besoin, réglages conseillés et équation de la loi d'eau conseillée -->

                <div class="Panneau_Loi_Eau">

                <h2>Analyse de la loi d'eau</h2>

<?php   // Équation de la loi d'eau : affichée en tête
        // du panneau, juste sous le titre, une seule fois (telle qu'elle est écrite
        // dans Loi_Eau_Equation.php — une seule analyse) ?>

                <p><strong>Équation de la loi d'eau :</strong></p>
                <p><?php echo htmlspecialchars($Equation_loi_eau) ?></p>

<?php   // Rappel des filtres actifs sur le graphe : la recette
        // active façonne le nuage de points, l'analyse la mentionne toujours ?>

                <h3>Filtres du nuage de points (recette active « <?php echo htmlspecialchars($Recette_active_loi_eau['recette']['nom']) ?> »)</h3>

                <ul class="Resume_Filtres">
<?php           if (empty($Resume_filtres_loi_eau)): ?>
                        <li>Aucun filtre actif</li>
<?php           else: ?>
<?php                   foreach ($Resume_filtres_loi_eau as $libelle_filtre => $description_filtre): ?>
                        <li><?php echo htmlspecialchars($libelle_filtre) ?> : <?php echo htmlspecialchars($description_filtre) ?></li>
<?php                   endforeach; ?>
<?php           endif; ?>
                </ul>

<?php   // L'analyse est GLOBALE et UNIQUE — une seule série de blocs
        // d'analyse, quel que soit le nombre de réglages détectés sur la période ?>
<?php   if ($Analyse_loi_eau['reg_besoin'] === null): ?>

                <p>Pas assez de données sur la période sélectionnée pour calculer la droite du besoin et en déduire les coefficients de la loi d'eau.</p>

<?php   else: ?>

<?php           // La PÉRIODE CHOISIE sur la page de paramétrage est rappelée à droite
            // du graphe, toujours, même sans réglage en base ; la consigne d'ambiance
            // vit dans l'équation affichée en tête ?>
                <p>Période analysée : du <?php echo date_format($Date_Debut_Loieau, 'd/m/Y') ?> au <?php echo date_format($Date_Fin_Loieau, 'd/m/Y') ?></p>

<?php           // Paramètres actuels de la PAC : les DERNIERS réglages disponibles
            // en base de données, sans restriction de période ni filtre — ils sont comparés
            // aux coefficients recommandés, avec une bannière DE CONFORMITÉ OU DE DIVERGENCE
            // BIEN VISIBLE juste à côté — une seule bannière,
            // commune à toute la période, affichée seulement si des réglages
            // actuels existent et qu'une recommandation a pu être calculée ?>
<?php           if ($Reglages_actuels_loi_eau !== null && $Analyse_loi_eau['pente_conseillee'] !== null): ?>

<?php                   if ($Analyse_loi_eau['conforme_recommandation']): ?>

                <p class="Banniere_Conformite">✅ Réglages actuels CONFORMES aux réglages recommandés</p>

<?php                   else: ?>

                <p class="Banniere_Divergence">⚠️ DIVERGENCE avec les réglages recommandés</p>

<?php                   endif; ?>
<?php           endif; ?>

<?php           if ($Analyse_loi_eau['pente_conseillee'] !== null): ?>

<?php                   // Tableau comparatif des réglages : une ligne par paramètre
                        // de la loi d'eau (Pente ligne 720, Translation ligne 721), une colonne par
                        // jeu de paramètres (actuels, théoriques, conseillés), plus lisible
                        // et plus compact que des listes empilées.
                        // L'horodatage du relevé utilisé est porté par l'en-tête de la
                        // colonne « Paramètres actuels ».
                        // Les couleurs de police des valeurs sont conservées : orange pour la
                        // loi théorique, vert pour la loi recommandée, comme les courbes du graphe.
                        // Colonne « Paramètres conseillés » : cases laissées VIDES quand les
                        // réglages conseillés sont les réglages actuels (conformité annoncée par
                        // la bannière, la recommandation n'a plus d'objet — ni la courbe verte sur
                        // le graphe) ; colonnes « actuels » vides si aucun réglage
                        // valide n'est disponible en base ?>
                <table class="Tableau_Reglages_Loi_Eau">
                        <tr>
                                <th>Paramètre</th>
                                <th><?php echo ($Reglages_actuels_loi_eau !== null ? 'Paramètres actuels (' . $Reglages_actuels_loi_eau['date'] . ')' : 'Paramètres actuels') ?></th>
                                <th class="Theorique">Paramètres théoriques</th>
                                <th class="Conseil">Paramètres conseillés (menu installateur)</th>
                        </tr>
                        <tr>
                                <td>Pente (ligne <?php echo $Ligne_Pente ?>)</td>
                                <td><?php echo ($Reglages_actuels_loi_eau !== null ? number_format($Reglages_actuels_loi_eau['pente'], 2, ',', ' ') : '') ?></td>
                                <td class="Theorique"><strong><?php echo number_format($Analyse_loi_eau['pente_exacte'], 2, ',', ' '); ?></strong></td>
                                <td class="Conseil"><?php echo (!$Analyse_loi_eau['conforme_recommandation'] ? '<strong>' . number_format($Analyse_loi_eau['pente_conseillee'], 2, ',', ' ') . '</strong>' : '') ?></td>
                        </tr>
                        <tr>
                                <td>Translation (ligne <?php echo $Ligne_Translation ?>)</td>
                                <td><?php echo ($Reglages_actuels_loi_eau !== null ? number_format($Reglages_actuels_loi_eau['translation'], 2, ',', ' ') . ' °C' : '') ?></td>
                                <td class="Theorique"><strong><?php echo number_format($Analyse_loi_eau['translation_exacte'], 2, ',', ' '); ?> °C</strong></td>
                                <td class="Conseil"><?php echo (!$Analyse_loi_eau['conforme_recommandation'] ? '<strong>' . number_format($Analyse_loi_eau['translation_conseillee'], 2, ',', ' ') . '</strong> °C' : '') ?></td>
                        </tr>
                </table>

<?php           else: ?>

                <p class="Alerte">Pas de conditions de chauffage suffisamment froides pour calculer les coefficients : il faut des relevés à des températures extérieures nettement inférieures à la consigne d'ambiance.</p>

<?php           endif; ?>

<?php   endif; ?>

                </div>

        </div>

    </body>

</html>
