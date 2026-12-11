<?php

/**
 * =====================================================================
 *  ValidationFichiers.php - Utilitaires pour la validation et gestion des fichiers CSV
 * 
 *  Ce fichier centralise toutes les fonctions liées à la validation des noms de fichiers
 *  et à la gestion des doublons pour les fichiers CSV provenant du serveur Siemens.
 * 
 *  Fonctions disponibles :
 *  - validerNomFichier() : Valide le nom d'un fichier CSV selon le format attendu
 *  - fichiersCSVIdentiques() : Compare le contenu de deux fichiers CSV
 *  - genererNomFichierUnique() : Génère un nom de fichier unique en ajoutant un suffixe si nécessaire
 *
 *  Historisation : le renommage en cas de doublon et l'écrasement
 *  d'un fichier au contenu identique sont tracés dans le journal en DEBUG.
 * =====================================================================
 */

// Journalisation : traçage du renommage des doublons de pièces jointes
include_once __DIR__ . '/JournalUtils.php';

/**
 * Valide le nom d'un fichier CSV selon le format attendu.
 * 
 * Format de base : trend_data_1_20AAAAAA.csv (25 caractères)
 * Avec suffixe pour doublons : trend_data_1_20AAAAAA_<suffixe>.csv
 * 
 * @param string $nomFichier Le nom du fichier à valider
 * @return bool True si le fichier est valide, false sinon
 */
function validerNomFichier(string $nomFichier): bool
{
    // Vérification de l'extension
    $ext = pathinfo($nomFichier, PATHINFO_EXTENSION);
    if (strtolower($ext) !== 'csv') {
        return false;
    }

    // Extraction du nom sans extension
    $nomSansExt = pathinfo($nomFichier, PATHINFO_FILENAME);

    // Pattern de base : trend_data_1_20 suivi de 6 chiffres
    $patternBase = '/^trend_data_1_20\d{6}$/';
    
    // Pattern avec suffixe : trend_data_1_20 suivi de 6 chiffres, puis _ suivi de n'importe quoi
    $patternAvecSuffixe = '/^trend_data_1_20\d{6}_.+$/';

    return preg_match($patternBase, $nomSansExt) || preg_match($patternAvecSuffixe, $nomSansExt);
}

/**
 * Compare le contenu de deux fichiers CSV.
 * 
 * @param string $fichier1 Chemin du premier fichier
 * @param string $fichier2 Chemin du deuxième fichier
 * @return bool True si les fichiers sont identiques, false sinon
 */
function fichiersCSVIdentiques(string $fichier1, string $fichier2): bool
{
    if (!file_exists($fichier1) || !file_exists($fichier2)) {
        return false;
    }
    
    return md5_file($fichier1) === md5_file($fichier2);
}

/**
 * Génère un nom de fichier unique en ajoutant un suffixe si nécessaire.
 * Vérifie aussi que le contenu est différent avant de renommer.
 * 
 * @param string $repertoire Le répertoire où vérifier l'existence
 * @param string $nomFichier Le nom de fichier original
 * @param string $contenu Le contenu du fichier à enregistrer
 * @return string Le nom de fichier unique
 */
function genererNomFichierUnique(string $repertoire, string $nomFichier, string $contenu = null): string
{
    $nomSansExt = pathinfo($nomFichier, PATHINFO_FILENAME);
    $ext = pathinfo($nomFichier, PATHINFO_EXTENSION);
    
    $nomUnique = $nomFichier;
    $compteur = 1;
    
    // Vérifier si le fichier existe déjà
    while (file_exists($repertoire . $nomUnique)) {
        // Si un contenu est fourni, vérifier si le fichier existant a le même contenu
        if ($contenu !== null) {
            $fichierExistant = $repertoire . $nomUnique;
            // Créer un fichier temporaire pour comparer
            $tempFile = tempnam(sys_get_temp_dir(), 'csv_');
            file_put_contents($tempFile, $contenu);
            
            if (fichiersCSVIdentiques($fichierExistant, $tempFile)) {
                // Trace DEBUG : le doublon porte exactement le même
                // contenu, l'existant est écrasé sans créer de copie
                journaliser('Doublon de pièce jointe au contenu identique : « '
                    . $repertoire . $nomUnique . ' » écrasé', 'DEBUG');
                unlink($tempFile);
                return $nomFichier;
            }
            unlink($tempFile);
        }

        $nomUnique = $nomSansExt . '_' . $compteur . '.' . $ext;
        $compteur++;
    }

    // Trace DEBUG : un fichier de même nom existait déjà avec un contenu
    // différent, la pièce jointe est enregistrée sous un nom suffixé
    if ($nomUnique !== $nomFichier) {
        journaliser('Doublon de pièce jointe renommé : « ' . $nomFichier . ' » enregistré sous « '
            . $nomUnique . ' »', 'DEBUG');
    }

    return $nomUnique;
}

?>
