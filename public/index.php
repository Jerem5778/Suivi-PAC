<?php
// La page d'index ne doit JAMAIS être servie depuis le cache du navigateur : une
// version en cache pourrait provoquer une soumission classique du formulaire et
// l'affichage brut du flux JSON réponse. Le paramètre ?v= du script JS force aussi
// son rechargement.
include_once __DIR__ . '/../app/code/Utils/CacheUtils.php';
envoyerEntetesNoCache();

// Assistant de première installation : tant que la configuration
// générée n'existe pas (private/parametres.json et private/secret.json), la
// page d'index redirige vers l'assistant. L'inclusion du chargeur ne produit
// AUCUNE sortie avant la redirection (aucune balise de fermeture PHP en fin
// de fichier), la redirection reste donc possible
include_once __DIR__ . '/../app/code/Utils/ConfigurationUtils.php';
if (!configurationGenereeExiste()) {
    header('Location: /app/code/Parametres/Assistant_Installation.php');
    exit;
}

// En-tête commun (marque, onglets,
// sélecteur de thème) rendu par la fonction partagée NavigationUtils.php
include_once __DIR__ . '/../app/code/Utils/NavigationUtils.php';
?>
<!DOCTYPE html>

<html>
    <head>
        
        <title>PAC — Accueil</title>

        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <?php
        // Anti-cache des feuilles de style : suffixe ?v= basé sur le
        // filemtime de chaque CSS (fonction partagée CacheUtils.php), pour forcer
        // le navigateur à recharger les feuilles quand elles changent — sinon une
        // feuille en cache prive le bouton du bilan de sa mise en forme
        include_once __DIR__ . '/../app/code/Utils/CacheUtils.php';
        $Version_styles = versionCacheFichiers(array(
            __DIR__ . '/../app/styles/Global_style.css',
            __DIR__ . '/../app/styles/Loader_style.css',
            __DIR__ . '/../app/styles/Index_style.css',
        ));
        ?>

        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />
        <link rel="stylesheet" href="/app/styles/Loader_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />
        <link rel="stylesheet" href="/app/styles/Index_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php echo baliseScriptTheme() ?>

        <?php include_once __DIR__ . '/../app/code/Variables/Variables_Donnees.php'; ?>
        <?php include __DIR__ . '/../app/scripts/Index_script.php'; ?>

    </head>
    
    <body>

        <!-- En-tête commun : marque PAC, onglets (onglet Accueil actif), thème -->
        <?php echo enteteCommun('Accueil') ?>

        <div class="Contenu_Page">

        <!-- ----------------------------------------------------------------------------------------------------------------------- -->
        <!--                                           div qui contient les formulaires                                              -->
        <!-- ----------------------------------------------------------------------------------------------------------------------- -->

            <div id="Formulaires">

<?php if ($Journal_Non_Configure): ?>
            <!-- Message bloquant : chemin du journal non renseigné dans la configuration —
                 l'import est désactivé -->
            <p class="Blocage_Journal"><?php echo $Message_Blocage_Journal ?></p>
<?php endif; ?>

            <!-- ----------------------- Bouton d'importation des nouveaux fichiers dans la base de données ---------------------------- -->

            <!-- Le formulaire est envoyé en AJAX (Demarrer_Import) : la page
                     reste affichée, la barre de progression et le bilan sont insérés dans
                     la div « Animation_chargement » pilotée par le flux d'événements
                     du serveur -->
                <form action="/app/code/Import_BDD/Importation.php" method="post" onsubmit="return (typeof Demarrer_Import === 'function') ? Demarrer_Import(this) : false;">

                    <h1> Importation des données </h1>

                    <!-- État de l'import : une ligne
                         par information, libellé à gauche / valeur à droite, badges pour
                         les comptes et l'état de la connexion IMAP -->
                    <div class="Infos_Import">
                        <p class="Info_Ligne">
                            <span class="Info_Libelle"> Répertoire des fichiers à importer </span>
                            <span class="Info_Valeur"> <?php echo ($repertoire !== '') ? htmlspecialchars($repertoire) : 'non renseigné dans la configuration' ?> </span>
                        </p>
                        <p class="Info_Ligne">
                            <span class="Info_Libelle"> Mails en attente </span>
                            <span class="Info_Valeur"> <span class="Badge"><?php echo $Quantite_mails_affichable ?></span>
                                 <span class="Badge <?php echo ($Etat_connexion_imap === 'OK') ? 'Badge_Ok' : 'Badge_Nok' ?>">Connexion IMAP : <?php echo $Etat_connexion_imap ?></span>
                            </span>
                        </p>
                        <p class="Info_Ligne">
                            <span class="Info_Libelle"> Fichiers en attente </span>
                            <span class="Info_Valeur"> <span class="Badge"><?php echo $Quantite_fichiers ?></span> </span>
                        </p>
                    </div>

                    <p <?php echo 'class="'.$Classe_Erreur.'"' ?> > <?php echo $Message_Erreur_Extension ?> </p>
                    <p <?php echo 'class="'.$Classe_Erreur.'"' ?> > <?php echo $Message_Erreur_Format ?> </p>
                
                    <input type="hidden" name="Quantite_mails" value="<?php echo $Quantite_mails_affichable ?>" />
                    <input type="hidden" name="Quantite_fichiers" value="<?php echo $Quantite_fichiers ?>" />
                
                    <p> <input type="submit" value="Importer les données" <?php echo 'class="'.$Classe_Normal.' Bouton_Principal"' ?> <?php echo $Attribut_Blocage_Journal ?> /> </p>

                </form>

            </div>

        </div>

        <!-- ----------------------------------------------------------------------------------------------------------------------- -->
        <!--                              div qui contient texte et de l'animation de chargement                                     -->
        <!-- ----------------------------------------------------------------------------------------------------------------------- -->

        <!-- 
            1 div est créée pour l'affichage du texte de chargement dont le contenu est rempli par le script en javascript
            1 espace 
            1 div est créée pour l'affichage du loader

            Ces 2 divs sont inclues dans une div dont la classe Taille_Element permet de récupérer la taille de ces 2 divs
            La classe Flex_Colonne_Centree (définie dans app/styles/Loader_style.css) centre le texte de la 1ere div
                et affiche le loader en display inline-block, compatible avec le centrage de texte....
            
            Enfin, tout cela est inclu dans une div qui n'est pas affichée à l'origine (display:none dans Loader_style.css).
            Son affichage est gérée par le script en javascript qui va passer le style display de none à flex
            La class centrage permet de centrer verticalement et horizontalement le contenu de la div dans elle-même.
        -->
        
        <!-- Libellé du bouton de retour du bilan : contextuel — sur
             l'accueil, il réaffiche les formulaires de la page -->
        <script type="text/javascript">window.Libelle_Retour_Bilan = "Revenir aux formulaires";</script>
        <!-- Paramètre de version (?v=) : force le rechargement du script quand il change -->
        <script type="text/javascript" src="/app/scripts/Loading_script.js?v=4.39"></script>

        <div id="Animation_chargement" class="Flex_Centrage_HV">

            <!-- Colonne flex align-items:center : le texte, le loader, la barre de progression
                 et le bouton « Arrêter » sont TOUJOURS centrés horizontalement, quelles que
                 soient leurs largeurs respectives -->
            <div class="Flex_Taille_Element Flex_Colonne_Centree">

                <div id="Chargement_Texte" class="Loader_Texte"></div>
                <br>
                <div class="loader"></div>

                <!-- Barre de progression et bouton « Arrêter » insérés ici par le flux
                     d'événements (importation des mails) : la page ne change jamais -->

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

        <!-- Bilan de l'opération en cours (import) : rempli par le flux
             d'événements, affiché à la place de l'animation une fois terminé -->

        <div id="Resultat_operation"></div>
          
    </body>
</html>
