<?php

/**
 * =====================================================================
 *  FichiersUtils.php - Opérations sur les fichiers et répertoires
 *
 *  Les patterns « lister le contenu d'un répertoire »,
 *  « créer un répertoire absent » et « déplacer un fichier » vivent ici,
 *  une seule fois, conformément à la règle du projet (« une fonction ne
 *  doit jamais être écrite deux fois »), avec des permissions
 *  harmonisées (0770).
 *
 *  Règles communes :
 *  - aucune journalisation dans ces fonctions : le résultat (bool ou
 *    tableau) est retourné à l'appelant, qui historise l'échec avec le
 *    message adapté à SON contexte métier (même logique que
 *    lireFichierJson() dans JsonUtils.php) ;
 *  - permissions harmonisées : 0770 (propriétaire et groupe
 *    uniquement, aucun droit pour les autres utilisateurs du serveur),
 *    seul mode conservé dans toute l'application.
 *
 *  Fonctions disponibles :
 *  - listerFichiers()           : Noms des fichiers d'un répertoire (triés, sans '.' ni '..')
 *  - creerRepertoireSiAbsent() : Création récursive d'un répertoire (0770)
 *  - deplacerFichier()         : Déplacement (renommage) d'un fichier
 * =====================================================================
 */

/**
 * Retourne les noms des fichiers et sous-répertoires d'un répertoire,
 * triés par ordre alphabétique croissant, SANS les entrées « . » et
 * « .. ». Retourne un tableau vide si le répertoire n'existe pas ou
 * n'est pas lisible : l'appelant décide du repli et de la journalisation
 * adaptée à son contexte.
 *
 * @param string $repertoire Chemin complet du répertoire à lister
 * @return array Noms des entrées triés (tableau vide si répertoire absent)
 */
function listerFichiers(string $repertoire): array
{
    if (!is_dir($repertoire)) {
        return array();
    }

    return array_values(array_diff(scandir($repertoire, SCANDIR_SORT_ASCENDING), array('.', '..')));
}

/**
 * Crée un répertoire (et ses parents manquants) s'il n'existe pas encore.
 * Les permissions sont harmonisées à 0770 dans toute l'application :
 * propriétaire et groupe, aucun droit pour les autres.
 * Retourne true si le répertoire existe à la sortie (déjà présent ou
 * créé), false si la création a échoué (droits en écriture manquants,
 * un fichier à la place d'un ancêtre...) : l'appelant journalise avec
 * son propre contexte.
 *
 * @param string $chemin      Chemin complet du répertoire à créer
 * @param int    $permissions Permissions du répertoire créé (0770 par défaut)
 * @return bool true si le répertoire existe, false si la création a échoué
 */
function creerRepertoireSiAbsent(string $chemin, int $permissions = 0770): bool
{
    if (is_dir($chemin)) {
        return true;
    }

    return mkdir($chemin, $permissions, true);
}

/**
 * Déplace (renomme) un fichier d'un chemin vers un autre, sur le même
 * système de fichiers. Retourne true en cas de succès, false sinon
 * (source absente, destination non inscriptible...) : l'appelant
 * journalise l'échec avec son propre contexte métier.
 *
 * @param string $source      Chemin complet du fichier à déplacer
 * @param string $destination Chemin complet de destination
 * @return bool true en cas de succès, false sinon
 */
function deplacerFichier(string $source, string $destination): bool
{
    return rename($source, $destination);
}

?>
