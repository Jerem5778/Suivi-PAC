<?php

/**
 * =====================================================================
 *  Importation_donnees_dans_bdd.php - Importation des données CSV dans la base MySQL
 *
 *  Ce script parcourt le répertoire de stockage des fichiers CSV et les importe
 *  dans la base de données MySQL en utilisant la commande LOAD DATA LOCAL INFILE.
 *
 *  Processus, par fichier :
 *  1. Vérification du nom du fichier (format valide)
 *  2. Exécution de la requête LOAD DATA LOCAL INFILE : c'est PHP qui lit le
 *     fichier dans son répertoire d'origine et transmet son contenu à MySQL via
 *     la connexion — aucun déplacement vers le répertoire secure_file_priv
 *     de MySQL n'est nécessaire (le fichier ne quitte jamais son répertoire)
 *  3. Déplacement du fichier traité vers le répertoire des fichiers traités
 *     (ou suppression après import réussi : GARDER_FICHIERS = 'NO')
 *
 *  FLUX D'ÉVÉNEMENTS : ce script n'affiche aucun texte — pendant l'étape
 *  « Import des fichiers dans la BDD » (texte de phase émis par le contrôleur
 *  Importation.php), il annonce la barre de progression (qui recommence à 0 ; total =
 *  nombre de fichiers présents, unité fichier(s), via app/code/Utils/FluxProgressionUtils.php)
 *  et la fait progresser à chaque fichier importé, puis retourne son bilan
 *  (lignes + erreurs) au contrôleur Importation.php.
 * =====================================================================
 */

include_once __DIR__ . '/../Utils/ConfigurationUtils.php';
include_once __DIR__ . '/../Utils/ValidationFichiers.php';
include_once __DIR__ . '/../Utils/DatabaseUtils.php';
include_once __DIR__ . '/../Utils/FluxProgressionUtils.php';
include_once __DIR__ . '/../Utils/JournalUtils.php';
// Opérations fichiers partagées : création de répertoires, liste des fichiers, déplacements
include_once __DIR__ . '/../Utils/FichiersUtils.php';

// Répertoires de données : sous-répertoires IMPOSÉS du stockage des données
// (paramètre REPERTOIRE_DONNEES) — l'utilisateur ne choisit que la
// racine, jamais ces noms
$repertoire = repertoireDonnees('CSV_A_Traiter');
$repertoire_traites = repertoireDonnees('CSV_Traites');
$repertoire_invalides = repertoireDonnees('CSV_Invalides');
$table = valeurConfiguration('parametre', 'TABLE');
$db = valeurConfiguration('parametre', 'DB');
$garderFichiers = valeurConfiguration('parametre', 'GARDER_FICHIERS');

// Garde-fou : sans répertoire de stockage des données, aucun import possible
// (message explicite, aucune erreur fatale — principe du chargeur)
if ($repertoire === '') {
	terminerFluxProgression('erreur', 'Importation en base : erreur', array(), array(
		'Le paramètre REPERTOIRE_DONNEES doit être renseigné dans la configuration : impossible d\'importer les fichiers CSV sans répertoire de stockage des données.',
	));
}

// ============================ VALIDATION DU PARAMÉTRAGE ============================

// Conservation des fichiers CSV après import réussi : 'YES' (Traites) ou 'NO' (supprimés)
if (!in_array($garderFichiers, ['YES', 'NO'], true)) {
	terminerFluxProgression('erreur', 'Importation en base : erreur', array(), array(
		"GARDER_FICHIERS doit valoir 'YES' ou 'NO' dans la configuration (valeur lue : '" . $garderFichiers . "')",
	));
}

// Trace DEBUG : paramétrage des fichiers validé
journaliser('Paramétrage des fichiers : GARDER_FICHIERS = ' . $garderFichiers
	. " — les fichiers importés seront " . ($garderFichiers === 'YES' ? ('déplacés vers ' . $repertoire_traites) : 'supprimés'), 'DEBUG');

// ============================ LISTE DES FICHIERS À IMPORTER ============================

// Tous les fichiers présents dans le répertoire d'import (y compris ceux qui
// viennent d'être enregistrés depuis les mails par l'étape précédente) ; le
// sous-répertoire CSV_A_Traiter peut ne pas exister encore (aucun mail
// n'y a encore déposé de fichier) : il est créé au besoin, l'import se
// poursuit alors avec zéro fichier (fonction partagée creerRepertoireSiAbsent(),
// permissions harmonisées à 0770)
if (!creerRepertoireSiAbsent($repertoire)) {
	terminerFluxProgression('erreur', 'Importation en base : erreur', array(), array(
		'Impossible de créer le sous-répertoire des fichiers CSV en attente d\'import dans le répertoire de stockage des données : vérifier les droits en écriture sur ce répertoire.',
	));
}

// Fonction partagée listerFichiers() : entrées « . » et « .. »
// exclues, tri alphabétique — aucun scandir réécrit ici
$fichiers = listerFichiers($repertoire);
$total = count($fichiers);

// Trace DEBUG : fichiers présents dans le répertoire d'import
journaliser('Fichiers à importer : ' . $total . ' — ' . ($total > 0 ? implode(', ', $fichiers) : 'répertoire vide'), 'DEBUG');
// Barre de progression de l'étape « Import des fichiers dans la BDD », qui RECOMMENCE
// À 0 : un fichier importé = un incrément. Le total est le nombre réel de fichiers
// présents dans le répertoire (y compris les CSV qui viennent d'être récupérés des mails).
annoncerBarreProgression($total, 'fichier(s)');

// ============================ BOUCLE D'IMPORTATION ============================

// Bilan de l'étape, retourné au contrôleur (Importation.php) pour le bilan final
$lignes = array();
$erreurs = array();
$indice = 0;

try {
	foreach ($fichiers as $fichier_a_importer) {
		$indice++;
		majProgressionFlux($indice, $total);

		// ============================ VALIDATION DU FICHIER ============================

		// Vérification du nom de fichier avant importation
		// Utilisation de la fonction centralisée validerNomFichier()
		if (!validerNomFichier($fichier_a_importer)) {
			$erreurs[] = 'le fichier "' . $fichier_a_importer . '" a un nom invalide et ne sera pas importé';
			// Déplacement du fichier invalide vers le répertoire des invalides
			// (création du répertoire et déplacement : fonctions partagées
			// creerRepertoireSiAbsent() / deplacerFichier())
			creerRepertoireSiAbsent($repertoire_invalides);
			if (!deplacerFichier($repertoire . $fichier_a_importer, $repertoire_invalides . $fichier_a_importer)) {
				$erreurs[] = 'déplacement du fichier invalide "' . $fichier_a_importer . '" vers "' . $repertoire_invalides . '" impossible';
			}
			continue;  // Passer au fichier suivant
		}

		// Trace DEBUG : nom de fichier validé, import depuis le répertoire d'origine
		journaliser('Fichier "' . $fichier_a_importer . '" (' . $indice . '/' . $total . ') : nom validé', 'DEBUG');

		// ============================ CONNEXION MySQL ============================

		// Ouverture de la connexion à la base de données
		// (true : lève une Exception au lieu de echo + exit, pour ne pas polluer le flux JSON)
		$dbb = obtenirConnexionMySQL(true);

		// ============================ REQUÊTE D'IMPORTATION ============================

		// Requête SQL de chargement du fichier CSV dans la table MySQL
		// Utilisation de LOAD DATA LOCAL INFILE : le mot LOCAL fait que c'est
		// PHP qui lit le fichier dans son répertoire d'origine et transmet son contenu
		// à MySQL via la connexion — secure_file_priv ne s'applique pas, le fichier
		// reste dans son répertoire du début à la fin
		$requete_remplissage = "LOAD DATA LOCAL INFILE '$repertoire$fichier_a_importer'
								IGNORE
								INTO TABLE $table
								FIELDS TERMINATED BY ';' ENCLOSED BY '' ESCAPED BY ''
								LINES STARTING BY '' TERMINATED BY '\\n'
								IGNORE 11 LINES
								(@date, @heure, $champ02, $champ03, $champ04, $champ05, $champ06, $champ07, $champ08, $champ09
								, $champ10, @ConsignePAC, $champ12, $champ13, $champ14, $champ15, $champ16
								, $champ17, $champ18, $champ19, @resistance1, @resistance2, @resistanceECS, $champ23, $champ24)
								SET $champ01 = DATE_FORMAT(STR_TO_DATE(CONCAT(@date, ' ', @heure), '%d.%m.%Y %H:%i:%s'), '%Y-%m-%d %H:%i:%s'),
								$champ11 = IF (@ConsignePAC = '----', REPLACE(@ConsignePAC, '----', '0'), @ConsignePAC),
								$champ20 = IF (@resistance1 = 'Marche', REPLACE(@resistance1, 'Marche', '50'), REPLACE(@resistance1, 'Arrêt', '0')),
								$champ21 = IF (@resistance2 = 'Marche', REPLACE(@resistance2, 'Marche', '50'), REPLACE(@resistance2, 'Arrêt', '0')),
								$champ22 = IF (@resistanceECS = 'Marche', REPLACE(@resistanceECS, 'Marche', '100'), REPLACE(@resistanceECS, 'Arrêt', '0'))";

		// Exécution de la requête avec gestion d'erreur (Exception, idem)
		executerRequete($dbb, $requete_remplissage, 'Erreur lors du remplissage de la table "' . $table . '" de la base de données "' . $db . '"', true);

		// Trace DEBUG : requête LOAD DATA LOCAL INFILE exécutée et lignes chargées
		journaliser('Fichier "' . $fichier_a_importer . '" : LOAD DATA LOCAL INFILE exécutée — '
			. mysqli_affected_rows($dbb) . ' ligne(s) chargée(s) dans la table « ' . $table . ' »', 'DEBUG');

		// ============================ FINALISATION ============================

		// Fermeture de la connexion MySQL
		fermerConnexionMySQL($dbb);

		// Trace de l'import réussi dans le journal, non affichée à l'écran
		journaliser('fichier "' . $fichier_a_importer . '" importé dans la table "' . $table . '"');

		// Destin du fichier CSV après import réussi : déplacé vers le répertoire
		// des fichiers traités si GARDER_FICHIERS vaut YES, sinon supprimé définitivement
		if ($garderFichiers === 'NO') {
			// Suppression définitive du fichier après import réussi
			if (!unlink($repertoire . $fichier_a_importer)) {
				throw new Exception('suppression du fichier "' . $fichier_a_importer . '" dans le répertoire "' . $repertoire . '" impossible');
			}
			journaliser('Fichier "' . $fichier_a_importer . '" supprimé après import', 'DEBUG');
		} else {
			// Sous-répertoire imposé Traites : créé au besoin (l'utilisateur ne
			// choisit que la racine du stockage des données) — fonctions
			// partagées creerRepertoireSiAbsent() / deplacerFichier()
			creerRepertoireSiAbsent($repertoire_traites);
			if (!deplacerFichier($repertoire . $fichier_a_importer, $repertoire_traites . $fichier_a_importer)) {
				// Déplacement vers le répertoire des fichiers traités : trace des fichiers déjà importés
				throw new Exception('déplacement du fichier "' . $fichier_a_importer . '" du répertoire "' . $repertoire . '" au répertoire "' . $repertoire_traites . '" impossible');
			}
			journaliser('Fichier "' . $fichier_a_importer . '" déplacé vers le répertoire des fichiers traités', 'DEBUG');
		}
	}
} catch (Exception $e) {
	// Erreur bloquante : événement 'erreur' (la page d'index affiche le bilan d'erreur,
	// journalisé automatiquement par terminerFluxProgression())
	terminerFluxProgression('erreur', 'Importation en base : erreur', $lignes, array_merge($erreurs, array($e->getMessage())));
}

$lignes[] = 'Bilan : ' . $indice . ' fichier(s) traité(s) sur ' . $total . ' présent(s) dans ' . $repertoire;

// Retourne le bilan de l'étape au contrôleur (Importation.php)
return array('lignes' => $lignes, 'erreurs' => $erreurs);

// NOTE : le retour à la page d'accueil est assuré par la page d'index elle-même
// (lien « Retour au menu » du bilan final affiché par le flux d'événements) :
// ce script n'est jamais appelé directement, uniquement via Importation.php.

?>
