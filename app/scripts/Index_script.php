<?php 

/**
 * =====================================================================
 *  Index_script.php - Préparation des données pour l'interface utilisateur
 * 
 *  Ce script est inclus par index.php et a pour rôle de :
 *  1. Vérifier que le chemin du journal est renseigné dans la configuration :
 *     sinon message explicite de blocage sur la page d'index, aucune action
 *     possible
 *  2. Compter les mails et fichiers en attente d'importation
 *  3. Vérifier la validité des fichiers présents dans le répertoire
 *  4. Déterminer les classes CSS d'affichage des messages d'erreur et d'information (app/styles/Index_style.css)
 * =====================================================================
 */

// Inclusion des variables et constantes
include_once __DIR__ . '/../code/Variables/Variables_Donnees.php';
include_once __DIR__ . '/../code/Utils/ConfigurationUtils.php';
include_once __DIR__ . '/../code/Utils/JournalUtils.php';
include_once __DIR__ . '/../code/Utils/ValidationFichiers.php';
// Opérations fichiers partagées : liste des fichiers du répertoire d'import
include_once __DIR__ . '/../code/Utils/FichiersUtils.php';
include_once __DIR__ . '/../code/Utils/ImapUtils.php';

// Répertoire des fichiers CSV à importer : sous-répertoire IMPOSÉ CSV_A_Traiter du
// stockage des données (paramètre REPERTOIRE_DONNEES, chargeur de
// configuration) : affiché sur la page et utilisé pour compter et vérifier les
// fichiers en attente
$repertoire = repertoireDonnees('CSV_A_Traiter');

// ---------------------------------------------------------------------------------------------------------------------------------------
//                                                 Contrôle du journal de l'application
// ---------------------------------------------------------------------------------------------------------------------------------------

// Vérification que le chemin du journal est renseigné dans la configuration
// (sous-répertoire Journal du stockage des données) : s'il n'est pas renseigné, un message explicite s'affiche
// en haut de la page d'index et le formulaire d'import est désactivé —
// aucune action n'est possible

    $Journal_Non_Configure = !journalConfigure();
    $Message_Blocage_Journal = $Journal_Non_Configure ? messageJournalNonConfigure() : '';
    $Attribut_Blocage_Journal = $Journal_Non_Configure ? 'disabled="disabled"' : '';

// ---------------------------------------------------------------------------------------------------------------------------------------
//                                                 Informations fichiers à importer
// ---------------------------------------------------------------------------------------------------------------------------------------

// Initialisation de variables

    $Erreur_fichiers = FALSE;
    $Message_Erreur_Extension = '';
    $Message_Erreur_Format = '';
    $Date_Premier = '';
    $Date_Dernier = '';

// Comptage du nombre de mails en attente d'être importés dans la BDD

    // État de la connexion IMAP : compterMailsSiemens()
    // renvoie -1 si la CONNEXION est impossible (boîte inaccessible), et le
    // nombre de mails sinon — 0 mail avec connexion réussie affiche donc
    // « OK »
    $Quantite_mails = compterMailsSiemens();
    $Etat_connexion_imap = ($Quantite_mails >= 0) ? 'OK' : 'NOK';
    if ($Quantite_mails < 0) {
        journaliser('Page d\'accueil : connexion IMAP impossible (comptage des mails en attente)', 'ERREUR');
    }
    $Quantite_mails_affichable = max(0, $Quantite_mails);   // Affichage et formulaires : -1 ne figure jamais

// Comptage du nombre de fichiers en attente d'être importés dans la BDD
// (répertoire de stockage non renseigné ou sous-répertoire CSV_A_Traiter pas
// encore créé — il l'est au premier enregistrement de mail : aucun fichier
// compté, message explicite — aucune erreur fatale, principe du chargeur de
// configuration). Fonction partagée listerFichiers() :
// entrées « . » et « .. » exclues du comptage
$fichiers = array();
$Quantite_fichiers = 0;
if ($repertoire !== '' && is_dir($repertoire)) {
    $fichiers = listerFichiers($repertoire);
    $Quantite_fichiers = count($fichiers);
} elseif ($repertoire !== '') {
    journaliser('Sous-répertoire CSV_A_Traiter du stockage des données encore absent : aucun fichier en attente d\'import', 'DEBUG');
}

// Vérification que tous les fichiers aient une bonne extension et le bon formatage

    if ($Quantite_fichiers > 0) {

        for ($i = 0; $i < $Quantite_fichiers; $i++) {
            
            if (!validerNomFichier($fichiers[$i])) {
                $ext = pathinfo($fichiers[$i], PATHINFO_EXTENSION);
                if (strtolower($ext) !== 'csv') {
                    $Message_Erreur_Extension = 'Attention, un fichier avec une extension ".'.$ext.'" dans le répertoire '.$repertoire;
                } else {
                    $Message_Erreur_Format = 'Le fichier "'.$fichiers[$i].'" semble suspect dans le répertoire '.$repertoire;
                }
                $Erreur_fichiers = TRUE;
            }
        }
    }

// Détermination de la classe CSS des balises d'affichage des messages d'erreur
    // Les classes Cache / Affiche sont définies dans app/styles/Index_style.css

    if ($Erreur_fichiers) {
        $Classe_Erreur = 'Affiche';
    } else {
        $Classe_Erreur = 'Cache';
    }

// Détermination de la classe CSS de la balise d'affichage de la période des fichiers

    if ((! $Erreur_fichiers) AND (($Quantite_fichiers > 0) OR ($Quantite_mails > 0))) {
        $Classe_Normal = 'Affiche';
    } else {
        $Classe_Normal = 'Cache';
    }

?>