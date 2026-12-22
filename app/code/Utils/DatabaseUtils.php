<?php

/**
 * =====================================================================
 *  DatabaseUtils.php - Utilitaires pour la gestion des connexions et opérations MySQL
 * 
 *  Ce fichier centralise toutes les fonctions liées à MySQL pour éviter la duplication
 *  de code entre les différents scripts de l'application.
 * 
 *  Fonctions disponibles :
 *  - ouvrirConnexionMySQL() : Ouvre une connexion à la base de données
 *  - fermerConnexionMySQL() : Ferme une connexion à la base de données
 *  - configurerUTF8() : Configure la connexion en UTF8MB4
 *  - obtenirConnexionMySQL() : Ouvre une connexion et la configure en UTF8MB4
 *  - lireBornesDatesReleves() : Dates mini et maxi réellement présentes dans
 *    une table (bornes cohérentes avec la base)
 *  - executerRequete() : Exécute une requête SQL avec gestion d'erreur
 *  - executerRequetePreparee() : Exécute une requête PRÉPARÉE (paramètres
 *    liés, jamais d'interpolation de saisie, partagée avec
 *    toute future requête filtrée par l'utilisateur) avec gestion d'erreur
 *
 *  Historisation : chaque échec de connexion ou de requête est
 *  tracé dans le journal au niveau ERREUR, y compris sur les chemins
 *  « historiques » (echo + exit) qui n'écrivent qu'à l'écran.
 *  En DEBUG, l'ouverture et la fermeture de la connexion sont tracées ICI,
 *  une seule fois pour tous les appelants (graphes, import, inventaire).
 *  La compaction des requêtes journalisées passe par compacterRequeteSql()
 *  (fonction partagée de JournalUtils.php, jamais dupliquée ici).
 * =====================================================================
 */

// Chargeur de configuration : identifiants et identification de la base
// lus via les fonctions partagées, jamais par des variables globales
include_once __DIR__ . '/ConfigurationUtils.php';
// Journalisation : traçage des échecs de connexion et de requête MySQL
include_once __DIR__ . '/JournalUtils.php';

/**
 * Ouvre une connexion à la base de données MySQL.
 *
 * Les quatre paramètres facultatifs servent au test de connexion des pages
 * de configuration : ils remplacent les valeurs de la
 * configuration en cours par des valeurs saisies non encore enregistrées.
 *
 * @param string|null $hote        Hôte MySQL à la place du paramètre HOST (test), ou null
 * @param string|null $utilisateur Utilisateur MySQL à la place du secret (test), ou null
 * @param string|null $motDePasse  Mot de passe MySQL à la place du secret (test), ou null
 * @param string|null $base        Base de données à la place du paramètre DB (test), ou null
 * @return mysqli|false La connexion MySQL ou false en cas d'échec
 */
function ouvrirConnexionMySQL(?string $hote = null, ?string $utilisateur = null, ?string $motDePasse = null, ?string $base = null)
{
    $dbb = mysqli_connect(
        $hote ?? valeurConfiguration('parametre', 'HOST'),
        $utilisateur ?? valeurConfiguration('secret', 'MYSQL_UTILISATEUR'),
        $motDePasse ?? valeurConfiguration('secret', 'MYSQL_MOTDEPASSE'),
        $base ?? valeurConfiguration('parametre', 'DB')
    );
    return $dbb;
}

/**
 * Ferme une connexion à la base de données MySQL.
 * 
 * @param mysqli $dbb La connexion MySQL à fermer
 * @return void
 */
function fermerConnexionMySQL($dbb): void
{
    if ($dbb !== false && $dbb !== null) {
        mysqli_close($dbb);
        journaliser('Connexion MySQL fermée', 'DEBUG');
    }
}

/**
 * Configure la connexion MySQL en UTF8MB4.
 * 
 * @param mysqli $dbb La connexion MySQL
 * @return bool True si la configuration a réussi, false sinon
 */
function configurerUTF8($dbb): bool
{
    return mysqli_set_charset($dbb, "utf8mb4");
}

/**
 * Ouvre une connexion MySQL et la configure en UTF8MB4.
 * En cas d'échec : affiche l'erreur et quitte, ou
 * lève une Exception si $lancerException est true — utilisé par les opérations
 * en flux d'événements, où un affichage polluerait le flux JSON.
 * 
 * @param bool $lancerException true pour lever une Exception au lieu de l'affichage + exit
 * @return mysqli La connexion MySQL configurée
 */
function obtenirConnexionMySQL(bool $lancerException = false): mysqli
{
    $host = valeurConfiguration('parametre', 'HOST');
    $db = valeurConfiguration('parametre', 'DB');

    // Création de la connexion sans établissement immédiat : mysqli_options() doit
    // être appelé AVANT mysqli_real_connect() pour être pris en compte
    $dbb = mysqli_init();
    if (!$dbb) {
        $message = 'Erreur lors de l\'initialisation de la connexion à la base "' . $db . '"';
        // Trace systématique dans le journal
        journaliser($message, 'ERREUR');
        if ($lancerException) {
            throw new Exception($message);
        }
        echo $message;
        exit();
    }

    // Autorisation du chargement local des fichiers côté client : la requête
    // LOAD DATA LOCAL INFILE de l'import des CSV fait lire le fichier par PHP et transmet
    // son contenu via la connexion — MySQL ne lit rien sur le disque, le répertoire
    // secure_file_priv n'est pas utilisé et le CSV reste dans son répertoire d'origine
    mysqli_options($dbb, MYSQLI_OPT_LOCAL_INFILE, 1);

    // Établissement effectif de la connexion avec les options précédemment définies
    if (!mysqli_real_connect($dbb, $host, valeurConfiguration('secret', 'MYSQL_UTILISATEUR'), valeurConfiguration('secret', 'MYSQL_MOTDEPASSE'), $db)) {
        $message = 'Erreur lors de la connexion à la base "' . $db . '" : ' . mysqli_connect_error();
        // Trace systématique dans le journal : le chemin
        // (echo + exit) n'écrit qu'à l'écran
        journaliser($message, 'ERREUR');
        if ($lancerException) {
            throw new Exception($message);
        }
        echo $message;
        exit();
    }

    // Trace DEBUG : connexion établie — ici uniquement, une seule
    // trace partagée pour tous les appelants (graphes, import, inventaire)
    journaliser('Connexion MySQL établie : hôte « ' . $host . ' », base « ' . $db . ' »', 'DEBUG');

    if (!mysqli_set_charset($dbb, "utf8mb4")) {
        $message = 'Erreur lors du chargement du jeu de caractères utf8mb4 : ' . mysqli_error($dbb);
        journaliser($message, 'ERREUR');
        if ($lancerException) {
            throw new Exception($message);
        }
        echo $message;
        exit();
    }
    
    return $dbb;
}

/**
 * Lit les dates MINI et MAXI réellement présentes dans une table.
 *
 * Les pages de paramétrage s'en servent pour borner les champs de saisie de
 * période : l'utilisateur ne peut demander que des dates disponibles dans la
 * base de données.
 *
 * @param mysqli $dbb     La connexion MySQL
 * @param string $colonne Nom de la colonne de date (liste blanche du code, jamais une saisie)
 * @param string $table   Nom de la table (chargeur de configuration)
 * @return array Tableau ('mini' => ?string, 'maxi' => ?string) au format SQL
 *               « Y-m-d » ; borne à null si elle est indisponible (table vide
 *               ou requête en échec, erreur déjà journalisée par
 *               executerRequete())
 */
function lireBornesDatesReleves($dbb, string $colonne, string $table): array
{
    $bornes = array('mini' => null, 'maxi' => null);

    $resultat = executerRequete($dbb, "SELECT MIN($colonne) AS date_mini, MAX($colonne) AS date_maxi FROM $table");

    if ($resultat === false) {
        return $bornes;
    }

    $ligne = mysqli_fetch_array($resultat);
    mysqli_free_result($resultat);

    if ($ligne !== null) {
        // La partie DATE suffit : la période du graphe loi d'eau est bornée au jour
        $bornes['mini'] = ($ligne['date_mini'] !== null) ? date_format(new DateTime($ligne['date_mini']), 'Y-m-d') : null;
        $bornes['maxi'] = ($ligne['date_maxi'] !== null) ? date_format(new DateTime($ligne['date_maxi']), 'Y-m-d') : null;
    }

    return $bornes;
}

/**
 * Exécute une requête SQL et gère les erreurs.
 * En cas d'échec avec $messageErreur renseigné : affiche l'erreur et quitte,
 * ou lève une Exception si $lancerException est true (flux d'événements).
 * 
 * @param mysqli $dbb La connexion MySQL
 * @param string $requete La requête SQL à exécuter
 * @param string $messageErreur Message d'erreur personnalisé
 * @param bool $lancerException true pour lever une Exception au lieu de l'affichage + exit
 * @return mysqli_result|false Le résultat de la requête ou false en cas d'échec
 */
function executerRequete($dbb, string $requete, string $messageErreur = '', bool $lancerException = false)
{
    $resultat = mysqli_query($dbb, $requete);
    if (!$resultat) {
        // Trace systématique dans le journal : l'erreur MySQL exacte
        // est historisée même quand $messageErreur est vide ou
        // quand l'échec prend le chemin de l'affichage (echo + exit)
        $erreurSql = mysqli_error($dbb);
        journaliser('Requête SQL en échec : ' . compacterRequeteSql($requete)
            . ' — ' . ($erreurSql ?: 'erreur inconnue'), 'ERREUR');

        if (!empty($messageErreur)) {
            $message = $messageErreur . ' : ' . $erreurSql;
            if ($lancerException) {
                throw new Exception($message);
            }
            echo $message;
            exit();
        }
    }
    return $resultat;
}

/**
 * Exécute une requête PRÉPARÉE et renvoie son résultat.
 *
 * Aucune valeur ne doit être interpolée dans $requete : chaque valeur
 * dynamique est un marqueur « ? » lié via $types / $valeurs (protection
 * contre l'injection SQL). Partagée par toutes les requêtes
 * filtrées par l'utilisateur : la préparation, la liaison,
 * l'exécution, la récupération du résultat et le tracage des échecs
 * ne doivent jamais être écrits deux fois.
 *
 * En cas d'échec (préparation, liaison, exécution ou récupération) :
 * l'erreur est journalisée en ERREUR avec $messageErreur en
 * préfixe, et null est renvoyé — le statement est toujours fermé.
 *
 * @param mysqli $dbb           La connexion MySQL
 * @param string $requete       Requête SQL avec marqueurs « ? »
 * @param string $types         Chaîne des types mysqli ('s', 'i', 'd'), un caractère par marqueur
 * @param array  $valeurs       Valeurs à lier, dans l'ordre des marqueurs
 * @param string $messageErreur Message d'erreur personnalisé (préfixe des traces)
 * @return mysqli_result|null Le résultat, ou null en cas d'échec
 */
function executerRequetePreparee($dbb, string $requete, string $types, array $valeurs, string $messageErreur = '')
{
    $prefixe = ($messageErreur !== '' ? $messageErreur . ' — ' : '');

    // Préparation : le statement est toujours nettoyé avant de sortir
    $requete_preparee = mysqli_prepare($dbb, $requete);

    if ($requete_preparee === false):
        journaliser($prefixe . 'Échec de préparation de la requête : ' . mysqli_error($dbb), 'ERREUR');
        return null;
    endif;

    // Liaison des paramètres (un type par marqueur, valeurs à lier dans l'ordre) ;
    // sans paramètre, la liaison réussit sans appel à mysqli_stmt_bind_param
    $liaison = true;
    if ($types !== ''):
          $liaison = mysqli_stmt_bind_param($requete_preparee, $types, ...$valeurs);
    endif;

    if (!$liaison):
        journaliser($prefixe . 'Échec de liaison des paramètres de la requête : ' . mysqli_stmt_error($requete_preparee), 'ERREUR');
        mysqli_stmt_close($requete_preparee);
        return null;
    endif;

    if (!mysqli_stmt_execute($requete_preparee)):
        journaliser($prefixe . 'Échec d\'exécution de la requête : ' . mysqli_stmt_error($requete_preparee), 'ERREUR');
        mysqli_stmt_close($requete_preparee);
        return null;
    endif;

    $resultat = mysqli_stmt_get_result($requete_preparee);

    if ($resultat === false):
        journaliser($prefixe . 'Échec de récupération du résultat de la requête : ' . mysqli_stmt_error($requete_preparee), 'ERREUR');
        mysqli_stmt_close($requete_preparee);
        return null;
    endif;

    mysqli_stmt_close($requete_preparee);

    return $resultat;
}

?>
