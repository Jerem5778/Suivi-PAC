<?php

/**
 * =====================================================================
 *  JsonUtils.php - Utilitaires de lecture et d'écriture des fichiers JSON
 *
 *  Fonctions partagées par toutes les fonctionnalités qui stockent des
 *  données en JSON sur le disque (recettes de filtres du graphe loi d'eau
 *  et la page de réglage des paramètres) :
 *  aucune ne doit réécrire ces mécanismes.
 *
 *  Règles communes (même logique que le journal de l'application) :
 *  - écritures avec LOCK_EX : deux requêtes simultanées ne peuvent pas
 *    se corrompre mutuellement le fichier ;
 *  - lectures tolérantes : un fichier absent ou illisible renvoie null,
 *    l'appelant décide du repli et de la journalisation adaptée à son
 *    contexte (les messages d'erreur parlent du métier, pas du JSON) ;
 *  - identifiants de fichier Jamais dérivés d'une saisie : validation
 *    [A-Za-z0-9_]{1,64} et génération côté serveur (random_bytes) pour
 *    qu'aucune saisie d'utilisateur ne puisse faire lire ou écrire un
 *    fichier hors du répertoire prévu.
 *
 *  Fonctions disponibles :
 *  - lireFichierJson()            : Lecture VALIDÉE d'un fichier JSON (ou null)
 *  - ecrireFichierJson()          : Écriture d'un tableau en JSON (LOCK_EX)
 *  - ecrireFichierJsonAtomique()  : Écriture ATOMIQUE (fichier temporaire + renommage, chmod 600)
 *  - validerIdentifiantFichier()  : Validation d'un identifiant de fichier
 *  - genererIdentifiantFichier()  : Génération d'un identifiant côté serveur
 * =====================================================================
 */

// Journalisation : avertissement sur lecture illisible
include_once __DIR__ . '/JournalUtils.php';

/**
 * Lit un fichier JSON et retourne son contenu décodé (tableau associatif).
 * Retourne null si le fichier est absent ou illisible (JSON invalide) :
 * l'appelant décide du repli et journalise avec son propre contexte.
 *
 * @param string $chemin Chemin complet du fichier JSON
 * @return array|null Contenu décodé, ou null si absent/illisible
 */
function lireFichierJson(string $chemin): ?array
{
    if (!is_file($chemin)):
        return null;
    endif;

    $donnees = json_decode((string) file_get_contents($chemin), true);

    if (!is_array($donnees)):
        return null;
    endif;

    return $donnees;
}

/**
 * Écrit un tableau dans un fichier JSON, avec LOCK_EX (aucune écriture
 * simultanée possible, même logique que le journal) et un rendu lisible
 * (retrait + accents non échappés). Retourne false en cas d'échec
 * (encodage impossible ou écriture refusée) : l'appelant journalise
 * avec son propre contexte.
 *
 * @param string $chemin  Chemin complet du fichier JSON à écrire
 * @param array  $donnees Données à stocker
 * @return bool true en cas de succès, false sinon
 */
function ecrireFichierJson(string $chemin, array $donnees): bool
{
    $contenu = json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    if ($contenu === false || file_put_contents($chemin, $contenu, LOCK_EX) === false):
        return false;
    endif;

    return true;
}

/**
 * Écriture ATOMIQUE d'un tableau dans un fichier JSON : on
 * n'écrit JAMAIS directement dans le fichier final — on écrit dans un
 * fichier temporaire, puis on le RENOMME (rename est atomique sur le disque).
 * Une écriture interrompue (coupure, crash) laisse donc toujours soit
 * l'ancien fichier, soit le nouveau complet, jamais un fichier à moitié
 * écrit et corrompu.
 *
 * Les fichiers générés reçoivent des droits restreints (chmod 600 : lecture/
 * écriture pour le seul utilisateur du serveur web, cf. documentation/Securite.md).
 *
 * @param string $chemin  Chemin complet du fichier JSON à écrire
 * @param array  $donnees Données à stocker
 * @return bool true en cas de succès complet, false sinon
 */
function ecrireFichierJsonAtomique(string $chemin, array $donnees): bool
{
    $contenu = json_encode($donnees, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    if ($contenu === false):
        return false;
    endif;

    // Écriture du FICHIER TEMPORAIRE puis renommage atomique : jamais d'écriture
    // directe — une écriture interrompue ne peut pas corrompre le fichier final
    $temporaire = $chemin . '.tmp';

    if (file_put_contents($temporaire, $contenu, LOCK_EX) === false):
        return false;
    endif;

    if (!rename($temporaire, $chemin)):
        @unlink($temporaire);
        return false;
    endif;

    // Droits restreints sur le fichier écrit (chmod 600,
    // documentation/Securite.md) : les échecs de chmod ne bloquent pas
    // l'écriture sur un système de fichiers qui ne les gère pas (Windows)
    @chmod($chemin, 0600);

    return true;
}

/**
 * Valide un identifiant de fichier (clé interne d'un fichier JSON du
 * répertoire d'une fonctionnalité) : pattern [A-Za-z0-9_]{1,64} uniquement.
 * Le nom de fichier n'est JAMAIS dérivé d'une saisie d'utilisateur ; cette
 * validation garantit qu'aucun identifiant ne peut faire lire ou écrire un
 * fichier hors du répertoire prévu (pas de « .. », de slash, etc.).
 */
function validerIdentifiantFichier(string $identifiant): bool
{
    return (bool) preg_match('/^[A-Za-z0-9_]{1,64}$/', $identifiant);
}

/**
 * Génère un identifiant de fichier côté serveur : préfixe + 8 caractères
 * hexadécimaux aléatoires (random_bytes, cryptographiquement sûr). Jamais
 * dérivé d'une saisie : le nom libre donné par l'utilisateur n'est qu'une
 * donnée du CONTENU du fichier, jamais de son nom.
 */
function genererIdentifiantFichier(string $prefixe = ''): string
{
    return $prefixe . bin2hex(random_bytes(4));
}

?>
