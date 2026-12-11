<?php

/**
 * =====================================================================
 *  StockageUtils.php - Stockage des données de l'application (thème)
 *
 *  Les fonctions de Utils/ sont rangées PAR THÈME, un fichier par
 *  thème. Ce fichier porte le thème « STOCKAGE DES
 *  DONNÉES » : la mécanique universelle qui désigne où l'application
 *  range ses données (racine choisie par l'utilisateur via le pointeur
 *  private/emplacement_donnees.json, sous-répertoires IMPOSÉS) et qui
 *  construit le chemin de N'IMPORTE QUEL fichier ou sous-répertoire
 *  de ce stockage — cheminFichierStockage() est LA fonction
 *  universelle de construction de chemin : aucune page ni aucun
 *  utilitaire ne recompose jamais un chemin de stockage lui-même.
 *
 *  Le pointeur private/emplacement_donnees.json contient UNIQUEMENT le
 *  chemin du stockage (paramètre REPERTOIRE_DONNEES, aucune valeur de
 *  réglage ni de secret) : les fichiers JSON vivant DANS le stockage,
 *  c'est lui qui permet de les trouver — point de départ de toute la
 *  configuration.
 *
 *  Fonctions disponibles :
 *  - cheminFichierStockage()   : Chemin universel d'un sous-répertoire ou fichier du stockage
 *  - cheminFichierPrive()      : Chemin universel d'un fichier du dossier private/ (non exposé par le serveur web)
 *  - sousRepertoiresDonnees()  : Noms et rôles des sous-répertoires IMPOSÉS (jamais écrits deux fois)
 *  - repertoireDonnees()       : Racine du stockage lue du pointeur (normalisée, '' si absente)
 * =====================================================================
 */

// Lecture validée du pointeur (lireFichierJson() : fichier absent ou
// corrompu => null, la racine vaut alors '' et l'appelant bloque l'action)
include_once __DIR__ . '/JsonUtils.php';

/**
 * Construit le chemin d'un sous-répertoire ou d'un fichier du stockage
 * des données : LA fonction universelle de construction de chemin
 * — la racine vient du pointeur private/emplacement_donnees.json
 * (repertoireDonnees()), le sous-répertoire est IMPOSÉ
 * (sousRepertoiresDonnees()) et le nom de fichier est fourni par l'appelant.
 * Le chemin est normalisé (séparateurs Unix, « / » final pour un
 * sous-répertoire) ; '' si le stockage n'est pas renseigné (l'appelant
 * bloque l'action concernée).
 *
 * Exemples :
 * - cheminFichierStockage('Journal')                    => <stockage>/Journal/
 * - cheminFichierStockage('Configuration', 'parametres.json')
 *                                                       => <stockage>/Configuration/parametres.json
 * - cheminFichierStockage()                             => <stockage>/
 *
 * @param string $sousRepertoire Nom du sous-répertoire imposé (ex : 'Journal',
 *                              '' pour la racine du stockage)
 * @param string $nomFichier    Nom du fichier visé ('' pour un répertoire)
 * @return string Le chemin normalisé, ou '' si le stockage n'est pas renseigné
 */
function cheminFichierStockage(string $sousRepertoire = '', string $nomFichier = ''): string
{
    return repertoireDonnees($sousRepertoire) . $nomFichier;
}

/**
 * Sous-répertoires IMPOSÉS du répertoire de stockage des données
 * (paramètre REPERTOIRE_DONNEES : UN SEUL
 * répertoire à renseigner pour TOUT, l'application organise elle-même ses
 * données dedans, l'utilisateur ne choisit pas les noms) :
 * - CSV_A_Traiter : fichiers CSV en attente d'import dans la base de données ;
 * - CSV_Traites   : fichiers CSV importés avec succès dans la base ;
 * - CSV_Invalides : fichiers CSV refusés par la validation avant import ;
 * - Parametres  : sauvegardes CSV des paramètres de la PAC (inventaire) ;
 * - Journal     : fichiers du journal mensuel de l'application ;
 * - Recettes    : recettes de filtres du graphe loi d'eau ;
 * - Configuration : fichiers JSON de la configuration (parametres.json et
 *   secret.json, tout au même endroit).
 * Fonction partagée : toute page ou tout utilitaire qui désigne un de ces
 * sous-répertoires passe par elle, les noms ne sont jamais écrits deux fois.
 *
 * @return array Noms des sous-répertoires imposés (clé = nom, valeur = rôle)
 */
function sousRepertoiresDonnees(): array
{
    return array(
        'CSV_A_Traiter'  => 'fichiers CSV en attente d\'import dans la base de données',
        'CSV_Traites'    => 'fichiers CSV importés avec succès dans la base de données',
        'CSV_Invalides'  => 'fichiers CSV refusés par la validation avant import',
        'Parametres' => 'sauvegardes CSV des paramètres de la PAC',
        'Journal'    => 'fichiers du journal mensuel de l\'application',
        'Recettes'   => 'recettes de filtres du graphe loi d\'eau',
        'Configuration' => 'fichiers JSON de la configuration (réglages et identifiants)',
    );
}

/**
 * Construit le chemin d'un fichier du dossier private/ de l'application :
 * fonction universelle, indépendante de toute fonctionnalité.
 * private/ n'est jamais exposé par le serveur web ni versionné : tout fichier
 * sensible vivant hors du stockage des données y est désigné par elle. Le
 * MINUSCULE pointeur emplacement_donnees.json (chemin du stockage seul,
 * aucune valeur de réglage ni de secret) est son cas d'usage : les fichiers
 * JSON de la configuration vivant DANS le stockage, il est impossible de
 * les lire pour savoir où il est — ce pointeur est le point de départ de
 * toute la configuration.
 *
 * @param string $nomFichier Nom du fichier visé dans private/ ('' : le dossier lui-même)
 * @return string Le chemin complet du fichier dans private/
 */
function cheminFichierPrive(string $nomFichier = ''): string
{
    return __DIR__ . '/../../../private/' . $nomFichier;
}

/**
 * Chemin complet d'un sous-répertoire du stockage des données : la racine
 * vient du fichier pointeur de private/ (emplacement_donnees.json), le
 * sous-répertoire est IMPOSÉ (sousRepertoiresDonnees()) — l'utilisateur ne
 * choisit que la racine.
 * Le chemin est normalisé (séparateurs Unix, « / » final) ; '' si le pointeur
 * n'est pas renseigné (l'appelant bloque l'action concernée).
 *
 * @param string $sousRepertoire Nom du sous-répertoire imposé (ex : 'CSV_A_Traiter'),
 *                              ou '' pour la racine du stockage
 * @return string Le chemin normalisé, ou '' si le stockage n'est pas renseigné
 */
function repertoireDonnees(string $sousRepertoire = ''): string
{
    // Racine lue du pointeur de private/ : les fichiers JSON vivant DANS le
    // stockage, c'est le pointeur (et non parametres.json) qui la porte
    $emplacement = lireFichierJson(cheminFichierPrive('emplacement_donnees.json'));
    $racine = rtrim(str_replace('\\', '/', trim((string) (($emplacement !== null) ? ($emplacement['REPERTOIRE_DONNEES'] ?? '') : ''))), '/');

    if ($racine === '') {
        return '';
    }

    if ($sousRepertoire === '') {
        return $racine . '/';
    }

    return $racine . '/' . $sousRepertoire . '/';
}

?>
