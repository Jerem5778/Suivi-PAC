<?php
// La page de sauvegarde ne doit JAMAIS être servie depuis le cache du
// navigateur : l'état du journal (blocage des actions) change à chaque
// réglage — mêmes en-têtes que index.php
include_once __DIR__ . '/../Utils/CacheUtils.php';
envoyerEntetesNoCache();

/**
 * =====================================================================
 *  Page_Sauvegarde.php - Onglet « Sauvegarde des paramètres »
 *
 *  La page accueille le bloc « Inventaire complet des
 *  datapoints (PAC et/ou serveur) » exporté en CSV :
 *  répertoire de sauvegarde, choix de la cible (PAC / Serveur /
 *  Les 2), bouton « Inventorier », lancement AJAX, barre de progression,
 *  bouton « Arrêter » et bilan.
 *
 *  À ne pas confondre avec la sauvegarde des RÉGLAGES de l'application
 *  (parametres.json / secret.json), qui reste sur la page
 *  Réglages (onglet « Réglages »).
 *
 *  Le formulaire est envoyé en AJAX (Demarrer_Sauvegarde) : la page reste
 *  affichée, le bouton « Arrêter » et la barre de progression sont insérés
 *  dans la div « Animation_chargement » pilotée par le flux d'événements du
 *  serveur (Sauvegarde_Complete.php) — les ids du flux sont
 *  EXACTEMENT ceux attendus par Loading_script.js, le script n'est pas
 *  réécrit. Le bouton du bilan est contextuel : « Retour à la page de
 *  sauvegarde ».
 *
 *  Si le journal de l'application n'est pas configuré, le bouton
 *  est désactivé : aucun inventaire n'est possible.
 * =====================================================================
 */

// Variables de la sauvegarde : répertoire de sauvegarde des CSV d'inventaire
include_once __DIR__ . '/../Variables/Variables_Sauvegarde.php';

// Journal de l'application : fonctions partagées JournalUtils.php — le blocage
// éventuel de l'inventaire suit SA page
include_once __DIR__ . '/../Utils/JournalUtils.php';
$Journal_Non_Configure = !journalConfigure();
$Message_Blocage_Journal = $Journal_Non_Configure ? messageJournalNonConfigure() : '';
$Attribut_Blocage_Journal = $Journal_Non_Configure ? 'disabled="disabled"' : '';

// En-tête commun (marque, onglets, sélecteur de thème — NavigationUtils.php)
include_once __DIR__ . '/../Utils/NavigationUtils.php';
?>
<!DOCTYPE html>

<html>

    <head>

        <title>PAC — Sauvegarde des paramètres</title>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <?php
        // Anti-cache des feuilles de style : suffixe ?v= basé sur le
        // filemtime de chaque CSS (fonction partagée CacheUtils.php)
        include_once __DIR__ . '/../Utils/CacheUtils.php';
        $Version_styles = versionCacheFichiers(array(
            __DIR__ . '/../../styles/Global_style.css',
            __DIR__ . '/../../styles/Loader_style.css',
        ));
        ?>

        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />
        <link rel="stylesheet" href="/app/styles/Loader_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php echo baliseScriptTheme() ?>

    </head>

    <body>

        <!-- En-tête commun : marque PAC, onglets (onglet Sauvegarde des
             paramètres actif), thème -->
        <?php echo enteteCommun('Sauvegarde des paramètres') ?>

        <div class="Contenu_Page">

            <div id="Formulaires">

<?php if ($Journal_Non_Configure): ?>
            <!-- Message bloquant : chemin du journal non renseigné dans la
                 configuration — inventaire impossible -->
                <p class="Blocage_Journal"><?php echo $Message_Blocage_Journal ?></p>
<?php endif; ?>

            <!-- Inventaire complet des datapoints (PAC et/ou serveur), exporté
                 en CSV : le formulaire est envoyé en AJAX (Demarrer_Sauvegarde),
                 la page reste affichée, le bouton « Arrêter » et la barre de
                 progression sont insérés dans la div « Animation_chargement »
                 pilotée par le flux d'événements du serveur -->
                <form action="/app/code/Sauvegarde_Parametres/Sauvegarde_Complete.php" method="post" onsubmit="return (typeof Demarrer_Sauvegarde === 'function') ? Demarrer_Sauvegarde(this) : false;">

                    <h1> Inventaire complet des datapoints (PAC et/ou serveur) </h1>

                    <p> Répertoire de sauvegarde : <?php echo $repertoire_parametres ?> </p>

                    <p> Type de sauvegarde :
                        <input type="radio" id="Type_Sauvegarde_PAC" name="type_sauvegarde" value="PAC" checked />
                        <label for="Type_Sauvegarde_PAC">PAC</label>
                        <input type="radio" id="Type_Sauvegarde_Serveur" name="type_sauvegarde" value="Serveur" />
                        <label for="Type_Sauvegarde_Serveur">Serveur</label>
                        <input type="radio" id="Type_Sauvegarde_Les_2" name="type_sauvegarde" value="Les_2" />
                        <label for="Type_Sauvegarde_Les_2">Les 2</label>
                    </p>

                    <p> <input type="submit" value="Inventorier" class="Bouton_Principal" <?php echo $Attribut_Blocage_Journal ?> /> </p>

                </form>

            </div>

        </div>

        <!-- Animation d'attente de l'inventaire : mêmes ids et mêmes classes
             que la page d'accueil, pilotées par Loading_script.js -->

        <!-- Libellé du bouton de retour du bilan : contextuel — sur
             la page Sauvegarde des paramètres, il réaffiche le formulaire de
             la page courante -->
        <script type="text/javascript">window.Libelle_Retour_Bilan = "Retour à la page de sauvegarde";</script>
        <!-- Paramètre de version (?v=) : force le rechargement du script quand il change -->
        <script type="text/javascript" src="/app/scripts/Loading_script.js?v=4.39"></script>

        <div id="Animation_chargement" class="Flex_Centrage_HV">

            <!-- Colonne flex align-items:center : le texte, le loader, la barre
                 de progression et le bouton « Arrêter » sont TOUJOURS centrés
                 horizontalement -->
            <div class="Flex_Taille_Element Flex_Colonne_Centree">

                <div id="Chargement_Texte" class="Loader_Texte"></div>
                <br>
                <div class="loader"></div>

                <!-- Barre de progression et bouton « Arrêter » insérés ici par le flux
                     d'événements : la page ne change jamais -->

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

        <!-- Bilan de l'inventaire : rempli par le flux d'événements, affiché à
             la place de l'animation une fois terminé -->

        <div id="Resultat_operation"></div>

    </body>

</html>
