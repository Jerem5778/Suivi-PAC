<?php

/**
 * =====================================================================
 *  Catalogues_Configuration.php - Données du paramétrage de l'application
 *
 *  Ce fichier porte les données PROPRES à la fonctionnalité
 *  Configuration (les catalogues des réglages et des secrets, et le nom
 *  des DEUX fichiers JSON de configuration) — elles ne sont pas
 *  universelles et vivent donc dans le répertoire de la fonctionnalité,
 *  pas dans Utils/. Le chargeur universel (ConfigurationUtils.php) les
 *  inclut : ce fichier reste une FEUILLE (aucune dépendance autre que
 *  la construction de chemin du stockage).
 *
 *  Fonctions disponibles :
 *  - fichierJsonConfiguration() : Chemin du fichier JSON de configuration (parametres.json / secret.json)
 *  - catalogueParametres()      : Catalogue des réglages fonctionnels (nom => valeur par défaut)
 *  - catalogueSecrets()         : Catalogue des secrets (identifiants et mots de passe)
 *  - catalogueConfiguration()   : Catalogue du type demandé ('parametre' ou 'secret')
 * =====================================================================
 */

// Construction universelle des chemins du stockage des données
include_once __DIR__ . '/../Utils/StockageUtils.php';

/**
 * Retourne le chemin du fichier JSON de configuration du type demandé —
 * les DEUX fichiers (réglages et identifiants) vivent côte à côte dans le
 * sous-répertoire IMPOSÉ Configuration du répertoire de stockage des
 * données (tout au même endroit) :
 * - parametres.json : réglages fonctionnels ;
 * - secret.json : identifiants et mots de passe.
 * Le chemin est construit par la fonction universelle
 * cheminFichierStockage() (StockageUtils.php) : '' tant que le stockage
 * n'est pas renseigné (l'assistant le saisit ; le stockage étant hors de
 * la racine web du serveur, les fichiers ne sont pas exposés, et
 * l'écriture atomique leur applique chmod 600).
 *
 * @param string $type 'parametre' (parametres.json) ou 'secret' (secret.json)
 * @return string Le chemin complet du fichier JSON ('' sans stockage renseigné)
 */
function fichierJsonConfiguration(string $type): string
{
    $nomFichier = ($type === 'parametre') ? 'parametres.json' : 'secret.json';

    return cheminFichierStockage('Configuration', $nomFichier);
}

/**
 * Catalogue des paramètres fonctionnels : nom => valeur par défaut.
 * Les défauts ne couvrent QUE les réglages qui ont un défaut sensé ;
 * tout ce qui dépend de l'installation (répertoires, adresses, identifiants)
 * reste « non renseigné » ('') et bloque les actions qui en dépendent.
 *
 * @return array Catalogue : nom => valeur par défaut
 */
function catalogueParametres(): array
{
    return array(
        // Boîte de réception (serveur IMAP) : hôte et port saisis séparément,
        // la référence de connexion avec accolades est construite par
        // referenceConnexionImap() (ImapUtils.php)
        'SERVEUR_IMAP'           => '',
        'PORT_IMAP'              => '993',
        'OBJET_FILTRE'           => '',
        'EXPEDITEUR_ADRESSE'     => '',
        // Tri et destination des mails
        'GARDER_MAILS_TRAITES'   => 'YES',
        'GARDER_MAILS_INVALIDES' => 'YES',
        'CORBEILLE_IMAP'         => '',
        'LABEL_TRAITES'          => '',
        'LABEL_INVALIDES'        => '',
        // Fichiers CSV des tendances : un SEUL répertoire de stockage des
        // données (paramètre REPERTOIRE_DONNEES) ; les sous-répertoires
        // (CSV_A_Traiter, CSV_Traites, CSV_Invalides, Parametres, Journal,
        // Recettes) sont IMPOSÉS et calculés
        // par repertoireDonnees() — l'utilisateur ne les choisit pas
        'GARDER_FICHIERS'        => 'YES',
        'REPERTOIRE_DONNEES'     => '',
        // Base de données MySQL (les identifiants sont dans le catalogue des secrets)
        'HOST'                   => '',
        'DB'                     => '',
        'TABLE'                  => '',
        // Serveur web OZW672 (sauvegarde des paramètres)
        'OZW672_IP'              => '',
        // Journal de l'application : les fichiers du journal
        // sont rangés dans le sous-répertoire imposé Journal du stockage des
        // données, jamais dans un répertoire à choisir séparément
        'JOURNAL_ACTIF'          => 'YES',
        'JOURNAL_NIVEAU'         => 'STANDARD',
    );
}

/**
 * Catalogue des secrets : nom => valeur par défaut. Un secret ne peut pas
 * avoir de défaut : il doit être saisi (assistant ou page de réglages).
 *
 * @return array Catalogue : nom => valeur par défaut
 */
function catalogueSecrets(): array
{
    return array(
        // Identifiants de la boîte de réception IMAP
        'COMPTE_MAIL'         => '',
        'MOT_DE_PASSE_MAIL'   => '',
        // Identifiants de la base de données MySQL
        'MYSQL_UTILISATEUR'   => '',
        'MYSQL_MOTDEPASSE'    => '',
        // Identifiants du serveur web OZW672
        'OZW672_UTILISATEUR'  => '',
        'OZW672_MOTDEPASSE'   => '',
    );
}

/**
 * Convention d'écriture des catalogues : nom du réglage => valeur par défaut.
 * Convention de lecture : si le nom n'est pas dans le catalogue, la valeur
 * lue est '' — un nom inconnu ne peut rien faire lire ni écrire.
 *
 * @param string $type 'parametre' ou 'secret'
 * @return array Le catalogue correspondant
 */
function catalogueConfiguration(string $type): array
{
    return ($type === 'parametre') ? catalogueParametres() : catalogueSecrets();
}

?>
