<?php
// La page de paramétrage ne doit JAMAIS être servie depuis le cache du
// navigateur : l'état du journal, la recette active et les valeurs par
// défaut changent — mêmes en-têtes que index.php
include_once __DIR__ . '/../Utils/CacheUtils.php';
envoyerEntetesNoCache();

/**
 * =====================================================================
 *  Page_Parametrage.php - Paramétrage du graphe loi d'eau
 *
 *  Onglet « Loi d'eau » de l'application : la page de configuration reçoit
 *  la période à analyser (dates de début ET de fin, durée libre)
 *  et lance l'affichage du graphe — chaque onglet ouvre la page de configuration de
 *  sa fonctionnalité, et c'est depuis cette page qu'on la lance.
 *
 *  Elle affiche le bloc « recette active » :
 *  nom de la recette utilisée à l'ouverture, résumé de ses filtres actifs,
 *  lien « modifier les filtres » vers la page dédiée Filtres_Loi_Eau.php.
 *
 *  La page s'ouvre en GET sans paramètre : le formulaire propose les DÉFAUTS
 *  actuels calculés côté serveur (date de fin = hier via dateFinDefautSql(),
 *  fonction partagée Utils/DateUtils.php : hier PLAFONNÉ à la
 *  dernière date réellement disponible en base ; date de début = 12 mois avant
 *  la date de fin, l'utilisateur pouvant remonter jusqu'à la première date
 *  disponible en base). Les champs sont BORNÉS par les dates réellement
 *  disponibles dans la base de données (lireBornesDatesReleves(), fonction
 *  partagée Utils/DatabaseUtils.php : la plage sélectionnable ne
 *  propose que des dates cohérentes avec la base).
 *  La génération reste un POST vers Graphe_loi_eau.php, avec l'animation
 *  d'attente existante (Show_Animation + Loader_style.css).
 *
 *  Si le journal de l'application n'est pas configuré, le bouton
 *  est désactivé : aucune génération n'est possible.
 * =====================================================================
 */

// Journal de l'application : fonctions partagées JournalUtils.php — le blocage
// éventuel du graphe suit SA page
include_once __DIR__ . '/../Utils/JournalUtils.php';
$Journal_Non_Configure = !journalConfigure();
$Message_Blocage_Journal = $Journal_Non_Configure ? messageJournalNonConfigure() : '';
$Attribut_Blocage_Journal = $Journal_Non_Configure ? 'disabled="disabled"' : '';

// Recette ACTIVE du graphe loi d'eau et résumé de ses filtres :
// fonctions partagées Recettes_Loi_Eau.php
include_once __DIR__ . '/Recettes_Loi_Eau.php';
$Recette_active_loi_eau = lireRecetteActive();
$Resume_filtres_loi_eau = resumerFiltresActifs($Recette_active_loi_eau['recette']);
$Recettes_Non_Configurees = !recettesConfigurees();

// Fonctions de dates partagées : date de fin par défaut plafonnée
include_once __DIR__ . '/../Utils/DateUtils.php';

// Bornes de dates disponibles dans la base : les champs du
// formulaire ne proposent que des dates réellement présentes en base —
// fonction partagée lireBornesDatesReleves() de DatabaseUtils.php, appelée
// une fois ici pour borner la saisie (page instantanée : requête MIN/MAX
// sans condition, exécutée à chaque chargement)
include_once __DIR__ . '/../Variables/Variables_Donnees.php';
include_once __DIR__ . '/../Utils/DatabaseUtils.php';

$Bornes_dates = array('mini' => null, 'maxi' => null);

try {
      $dbb_bornes = obtenirConnexionMySQL(true);
      $Bornes_dates = lireBornesDatesReleves($dbb_bornes, $champ01, valeurConfiguration('parametre', 'TABLE'));
      fermerConnexionMySQL($dbb_bornes);
} catch (Exception $exception_bornes) {
      // Base inaccessible : les champs ne sont pas bornés (pas de blocage de la
      // page), l'utilisateur peut saisir — la génération du graphe affichera
      // alors l'erreur réelle de connexion
      journaliser('Impossible de lire les bornes de dates pour le paramétrage loi d\'eau : ' . $exception_bornes->getMessage(), 'ERREUR');
}

// Valeurs par défaut du formulaire : date de fin = hier PLAFONNÉ à
// la dernière date disponible en base (fonction partagée dateFinDefautSql() de
// DateUtils.php — la trace indique le plafonnement quand il s'applique),
// date de début = 12 mois avant cette date de fin par défaut, bornée à la
// première date disponible en base
$Fin_defaut = dateFinDefautSql($Bornes_dates['maxi']);
if ($Bornes_dates['maxi'] !== null && $Fin_defaut < dateHierSql()):
      journaliser('Paramétrage loi d\'eau : date de fin par défaut du ' . $Fin_defaut . ' (hier plafonné à la dernière date disponible en base)', 'DEBUG');
endif;

// Valeur par défaut de la date de début : 12 mois avant la date de FIN PAR
// DÉFAUT (elle-même plafonnée à la dernière date en base), bornée
// à la première date disponible en base
$Debut_defaut = date_format(date_sub(new DateTime($Fin_defaut, new DateTimeZone('Europe/Paris')), new DateInterval('P12M')), 'Y-m-d');
if ($Bornes_dates['mini'] !== null && $Debut_defaut < $Bornes_dates['mini']):
      $Debut_defaut = $Bornes_dates['mini'];
endif;

// Trace DEBUG : bornes proposées par le formulaire, cohérentes avec la base
journaliser('Paramétrage loi d\'eau : bornes de dates proposées du '
    . ($Bornes_dates['mini'] ?? '?') . ' au ' . ($Bornes_dates['maxi'] ?? '?'), 'DEBUG');

// En-tête commun (marque, onglets, sélecteur de thème — NavigationUtils.php)
include_once __DIR__ . '/../Utils/NavigationUtils.php';
?>
<!DOCTYPE html>

<html>

    <head>

        <title>PAC — Loi d'eau</title>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <?php
        // Anti-cache des feuilles de style : suffixe ?v= basé sur le
        // filemtime de chaque CSS (fonction partagée CacheUtils.php)
        include_once __DIR__ . '/../Utils/CacheUtils.php';
        $Version_styles = versionCacheFichiers(array(
            __DIR__ . '/../../styles/Global_style.css',
            __DIR__ . '/../../styles/Loader_style.css',
            __DIR__ . '/../../styles/Graphe_loi_eau_style.css',
        ));
        ?>

        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />
        <link rel="stylesheet" href="/app/styles/Loader_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />
        <!-- Styles de la page loi d'eau : résumé de la recette active -->
        <link rel="stylesheet" href="/app/styles/Graphe_loi_eau_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php echo baliseScriptTheme() ?>

    </head>

    <body>

        <!-- En-tête commun : marque PAC, onglets (onglet Loi d'eau actif), thème -->
        <?php echo enteteCommun('Loi d\'eau') ?>

        <div class="Contenu_Page">

            <div id="Formulaires">

<?php if ($Journal_Non_Configure): ?>
            <!-- Message bloquant : chemin du journal non renseigné dans la
                 configuration — génération impossible -->
                <p class="Blocage_Journal"><?php echo $Message_Blocage_Journal ?></p>
<?php endif; ?>

            <!-- Formulaire du graphe « Loi d'eau » : POST vers la page d'affichage
                 du graphe, l'animation d'attente (Show_Animation) se joue pendant
                 la navigation vers le graphe -->
                <form action="/app/code/Graphe_loi_eau/Graphe_loi_eau.php" method="post" onsubmit="Show_Animation(3);">

                    <h1> Paramétrage du graphe « Loi d'eau » </h1>

                    <p> Entrez la date de début :
                        <input  type="date"
                                id="Date_Debut_Loieau"
                                name="Date_Debut_Loieau"
                                value="<?php echo $Debut_defaut; ?>"
<?php           if ($Bornes_dates['mini'] !== null): ?>
                                min="<?php echo $Bornes_dates['mini']; ?>"
<?php           endif; ?>
<?php           if ($Bornes_dates['maxi'] !== null): ?>
                                max="<?php echo $Bornes_dates['maxi']; ?>"
<?php           endif; ?>
                                required
                        />
                    </p>
                    <p> Entrez la date de fin :
                        <input  type="date"
                                id="Date_Fin_Loieau"
                                name="Date_Fin_Loieau"
                                value="<?php echo $Fin_defaut; ?>"
<?php           if ($Bornes_dates['mini'] !== null): ?>
                                min="<?php echo $Bornes_dates['mini']; ?>"
<?php           endif; ?>
<?php           if ($Bornes_dates['maxi'] !== null): ?>
                                max="<?php echo $Bornes_dates['maxi']; ?>"
<?php           endif; ?>
                                required
                        />
                    </p>
                    <p> Recette active (utilisée à l'ouverture) : <strong><?php echo htmlspecialchars($Recette_active_loi_eau['recette']['nom']) ?></strong>
                        <a href="/app/code/Graphe_loi_eau/Filtres_Loi_Eau.php">(modifier les filtres)</a>
                    </p>
<?php               if ($Recettes_Non_Configurees): ?>
                    <p class="Recettes_Non_Configurees">Le répertoire de stockage des données n'est pas renseigné : les recettes ne peuvent pas être créées, modifiées, sauvegardées ni activées — le graphe loi d'eau fonctionne avec les filtres par défaut définis dans le code.</p>
<?php               endif; ?>
                    <ul class="Resume_Recette_Index">
<?php                   if (empty($Resume_filtres_loi_eau)): ?>
                        <li>Aucun filtre actif</li>
<?php                   else: ?>
<?php                       foreach ($Resume_filtres_loi_eau as $libelle_filtre => $description_filtre): ?>
                        <li><?php echo htmlspecialchars($libelle_filtre) ?> : <?php echo htmlspecialchars($description_filtre) ?></li>
<?php                       endforeach; ?>
<?php                   endif; ?>
                    </ul>
                    <p> <input type="submit" value="Afficher le graphe" class="Bouton_Principal" <?php echo $Attribut_Blocage_Journal ?> /> </p>
                </form>

            </div>

        </div>

        <!-- Animation d'attente pendant la génération du graphe : mêmes ids et
             mêmes classes que la page d'accueil, pilotées par Loading_script.js -->

        <!-- Paramètre de version (?v=) : force le rechargement du script quand il change -->
        <script type="text/javascript" src="/app/scripts/Loading_script.js?v=4.39"></script>

        <div id="Animation_chargement" class="Flex_Centrage_HV">

            <div class="Flex_Taille_Element Flex_Colonne_Centree">

                <div id="Chargement_Texte" class="Loader_Texte"></div>
                <br>
                <div class="loader"></div>

                <div id="zone_progression">
                    <div class="Barre_Progression_Conteneur">
                        <div id="barre_progression"></div>
                    </div>
                    <p id="texte_progression"></p>
                </div>

                <div id="zone_arret">
                    <button type="button" id="bouton_arret" onclick="Demander_Arret();">Arrêter</button>
                    <p class="Precisions_Arret">L'arrêt prend effet à la fin de l'opération en cours (noeud d'arbre ou datapoint) ; les données déjà collectées sont exportées.</p>
                </div>

            </div>

        </div>

        <!-- Bilan (jamais affiché ici : la page navigue vers le graphe, mais les
             ids restent exposés pour Loading_script.js) -->

        <div id="Resultat_operation"></div>

    </body>

</html>
