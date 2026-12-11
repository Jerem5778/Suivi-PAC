<?php

/**
 * =====================================================================
 *  CacheUtils.php - Version de cache (anti-cache navigateur) des fichiers statiques
 *
 *  Les feuilles de style et scripts servis SANS paramètre de version restent
 *  en cache navigateur : une feuille CSS périmée peut alors être appliquée
 *  avec une nouvelle page (exemple : le bouton « Retour au menu », défini dans
 *  Global_style.css, s'afficherait comme un simple lien tant que le CSS
 *  périmé serait servi).
 *
 *  Fonctions disponibles :
 *  - versionCacheFichiers() : Retourne le suffixe « ?v=... » à ajouter à l'URL
 *    d'un groupe de fichiers statiques (concaténation de leurs filemtime)
 *  - envoyerEntetesNoCache() : En-têtes HTTP interdisant au navigateur de
 *    servir la page depuis son cache
 * =====================================================================
 */

/**
 * Retourne le suffixe de version de cache à ajouter à l'URL d'un groupe de
 * fichiers statiques (CSS, JS) : « ?v= » suivi de la concaténation des
 * filemtime de chaque fichier. Dès qu'un fichier change, le suffixe change
 * et le navigateur recharge le fichier au lieu de servir son cache.
 *
 * Un fichier absent contribue « 0 » (le suffixe reste défini).
 *
 * @param array $fichiers Les chemins absolus des fichiers à versionner
 * @return string Le suffixe « ?v=... » (exemple : « ?v=1735689600170368960017356896500 »)
 */
function versionCacheFichiers(array $fichiers): string
{
    $version = '?v=';
    foreach ($fichiers as $fichier) {
        $version .= (is_file($fichier) ? (string)filemtime($fichier) : '0');
    }
    return $version;
}

/**
 * Envoie les en-têtes HTTP qui interdisent au navigateur de servir la page
 * depuis son cache (une page en cache masque un
 * changement d'état de la configuration ou du journal).
 *
 * Doit être appelée AVANT toute sortie HTML (les en-têtes HTTP ne peuvent
 * plus être modifiés après).
 *
 * @return void
 */
function envoyerEntetesNoCache(): void
{
    header('Cache-Control: no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
}

?>
