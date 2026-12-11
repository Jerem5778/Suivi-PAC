<?php

/**
 * =====================================================================
 *  ConfigurationUtils.php - Chargeur centralisé de la configuration
 *
 *  Les fonctions de Utils/ sont rangées PAR THÈME, un fichier
 *  par thème. Ce fichier porte le thème « CONFIGURATION DE
 *  L'APPLICATION » : lecture (valeurConfiguration(), consommée par TOUTES
 *  les fonctionnalités) et écriture atomique. Les thèmes voisins sont
 *  séparés : StockageUtils.php porte le
 *  stockage des données (racine, sous-répertoires, construction des
 *  chemins) et les données propres au paramétrage (catalogues, nom des
 *  fichiers JSON) vivent dans
 *  app/code/Parametres/Catalogues_Configuration.php, inclus ci-dessous.
 *
 *  PRÉALABLE TECHNIQUE de la page de réglages : ce fichier est l'unique
 *  point d'accès à la configuration de l'application. Aucune page ni
 *  aucun utilitaire ne doit lire directement une constante ou une variable
 *  de paramétrage : tout passe par les fonctions partagées ci-dessous,
 *  exactement comme le journal passe par JournalUtils.php.
 *
 *  La configuration vit dans deux fichiers JSON (tout
 *  est rangé AVEC les données, au même endroit) :
 *  - <stockage des données>/Configuration/parametres.json : réglages
 *    fonctionnels ;
 *  - <stockage des données>/Configuration/secret.json : identifiants et
 *    mots de passe.
 *  Le stockage étant désigné par l'utilisateur, un MINUSCULE fichier
 *  « pointeur » reste à un emplacement FIXE, dans private/ (jamais exposé
 *  par le serveur web, jamais versionné) : private/emplacement_donnees.json
 *  contient UNIQUEMENT le chemin du stockage (paramètre
 *  REPERTOIRE_DONNEES, aucune valeur de réglage ni de secret) — sans lui,
 *  l'application ne saurait pas où trouver ses fichiers JSON.
 *  Tout est créé par l'assistant de première installation et mis à jour
 *  par la page de réglages (écriture atomique — le test réel des connexions
 *  AVANT l'écriture suffit : aucun retour arrière n'est nécessaire, le
 *  mécanisme a été retiré du code).
 *
 *  Sources de lecture, par ordre de priorité :
 *  1. <stockage des données>/Configuration/parametres.json et secret.json ;
 *  2. les valeurs par défaut définies dans le code (catalogues ci-dessous),
 *     uniquement pour les réglages qui ont un défaut sensé (interrupteurs
 *     YES/NO, niveau de détails du journal) — les autres (répertoires,
 *     adresses, identifiants) restent « non renseignés » ('') et bloquent
 *     les actions qui en dépendent.
 *
 *  Robustesse : un fichier JSON absent ou corrompu ne provoque JAMAIS
 *  d'erreur fatale (page blanche, crash) — l'application se charge et
 *  réagit selon le cas (repli sur les valeurs par défaut ; corruption
 *  journalisée en ERREUR avec le nom du fichier, jamais son contenu).
 *  Sans configuration générée, la page d'index redirige vers l'assistant
 *  de première installation (configurationGenereeExiste()).
 *
 *  Sécurité (frontière secret / réglages) :
 *  - deux fichiers distincts : aucun identifiant ne peut atterrir dans un
 *    export de réglages ou un affichage de debug ;
 *  - aucune valeur de paramètre (et encore plus de secret) n'est jamais
 *    journalisée ici : le journal ne mentionne au plus le NOM du
 *    paramètre concerné.
 *
 *  Fonctions disponibles :
 *  - valeurConfiguration()           : Valeur d'un réglage ('parametre') ou d'un secret ('secret') — UNE fonction paramétrée
 *  - valeurConfigurationRenseignee() : Un réglage ou un secret est-il renseigné ? (même paramétrage)
 *  - configurationGenereeExiste()   : La configuration JSON générée existe-t-elle ?
 *  - enregistrerParametres()        : Écriture ATOMIQUE des réglages (parametres.json)
 *  - enregistrerConfiguration()     : Écriture ATOMIQUE du type demandé (les secrets s'écrivent : enregistrerConfiguration('secret', ...))
 *  - enregistrerEmplacementDonnees(): Écrit le pointeur du stockage (private/emplacement_donnees.json)
 * =====================================================================
 */

// Journalisation des rejets (fichiers corrompus)
include_once __DIR__ . '/JournalUtils.php';
// Primitive d'écriture atomique des fichiers JSON
include_once __DIR__ . '/JsonUtils.php';
// Stockage des données : racine, pointeur private/emplacement_donnees.json et
// construction universelle des chemins (thème séparé)
include_once __DIR__ . '/StockageUtils.php';
// Opérations fichiers partagées : création du répertoire de configuration
include_once __DIR__ . '/FichiersUtils.php';
// Données propres au paramétrage : catalogues des réglages/secrets et chemins
// des DEUX fichiers JSON (fichiers de la fonctionnalité Configuration)
include_once __DIR__ . '/../Parametres/Catalogues_Configuration.php';





/**
 * Résout la configuration du type demandé : pour chaque nom du catalogue,
 * la priorité est le fichier JSON (parametres.json dans private/, ou
 * secret.json dans le stockage des données), puis la valeur par défaut du code — il n'existe
 * AUCUNE autre source de configuration. Le résultat est mis en cache pour
 * tout le script (lectures répétées gratuites), et la segmentation du
 * cache par type conserve la frontière secret / réglages.
 *
 * La corruption éventuelle d'un fichier JSON est journalisée APRÈS la
 * résolution : le journal utilise lui-même cette configuration, et le
 * message d'erreur ne cite que le NOM du fichier, jamais son contenu.
 *
 * @param string $type 'parametre' ou 'secret'
 * @return array Configuration résolue : nom => valeur (chaîne, jamais null)
 */
function configurationResolue(string $type): array
{
    static $resolue = array();
    static $generation = -1;

    // Invalidation après une écriture de configuration (assistant, page de
    // réglages) : la clé de génération a changé, tout le
    // cache est reconstruit à partir du fichier du disque
    $generationActuelle = etatGenerationConfiguration();
    if ($generationActuelle !== $generation) {
        $resolue = array();
        $generation = $generationActuelle;
    }

    if (isset($resolue[$type])) {
        return $resolue[$type];
    }

    $messagesJournalDifferes = array();

    // Lecture validée du fichier JSON (absent ou corrompu => null) ; pour les
    // secrets, le chemin vaut '' tant que le stockage des données n'existe pas
    $json = null;
    $cheminJson = fichierJsonConfiguration($type);
    if ($cheminJson !== '' && is_file($cheminJson)) {
        $json = lireFichierJson($cheminJson);
        if ($json === null) {
            $messagesJournalDifferes[] = basename($cheminJson)
                . ' : fichier de configuration illisible ou corrompu — repli sur les valeurs par défaut du code';
        }
    }

    $valeurs = array();
    foreach (catalogueConfiguration($type) as $nom => $defaut) {

        // Valeur explicite du JSON : elle l'emporte même vide (l'utilisateur
        // a le droit de vider un réglage depuis l'application)
        if ($json !== null && array_key_exists($nom, $json)) {
            $valeurs[$nom] = is_scalar($json[$nom]) ? (string) $json[$nom] : '';
            continue;
        }

        // Défaut du code, uniquement pour les réglages concernés
        $valeurs[$nom] = $defaut;
    }

    $resolue[$type] = $valeurs;

    // Rejets journalisés après résolution : le journal peut maintenant
    // lire sa propre configuration sans récursivité (seules
    // les erreurs sont TOUJOURS historisées)
    foreach ($messagesJournalDifferes as $message) {
        journaliser($message, 'ERREUR');
    }

    return $resolue[$type];
}

/**
 * Retourne la valeur d'un réglage ou d'un secret du catalogue du type
 * demandé. Sans configuration réelle, les
 * réglages sans défaut sensé valent '' (« non renseigné ») : les actions
 * qui en dépendent restent bloquées, sur le principe appliqué au
 * journal.
 *
 * FRONTIÈRE DE SÉCURITÉ : un secret ('secret' en premier paramètre) n'est
 * jamais appelé pour remplir un contenu affiché ou exporté — seulement
 * pour établir une connexion ou vérifier qu'il est configuré.
 *
 * @param string $type 'parametre' (réglage fonctionnel) ou 'secret' (identifiant/mot de passe)
 * @param string $nom  Le nom dans le catalogue du type
 * @return string La valeur (jamais null)
 */
function valeurConfiguration(string $type, string $nom): string
{
    $valeurs = configurationResolue($type);
    return $valeurs[$nom] ?? '';
}

/**
 * Indique si un réglage ou un secret du type demandé est renseigné
 * (valeur non vide après trim) : fonctions et pages s'en servent pour
 * bloquer proprement les actions qui en dépendent, sans erreur fatale.
 *
 * @param string $type 'parametre' ou 'secret'
 * @param string $nom  Le nom dans le catalogue du type
 * @return bool True si la valeur est renseignée, false sinon
 */
function valeurConfigurationRenseignee(string $type, string $nom): bool
{
    return trim(valeurConfiguration($type, $nom)) !== '';
}




/**
 * Écrit le fichier pointeur de private/ (chemin du stockage des données
 * seul, aucune valeur de réglage ni de secret) : écriture atomique, comme
 * les fichiers JSON de configuration.
 *
 * @param string $racine La racine du stockage des données (normalisée)
 * @return bool true si l'écriture a réussi, false sinon
 */
function enregistrerEmplacementDonnees(string $racine): bool
{
    $ok = ecrireFichierJsonAtomique(cheminFichierPrive('emplacement_donnees.json'), array('REPERTOIRE_DONNEES' => $racine));

    // Invalidation du cache de lecture : les chemins des fichiers JSON de
    // configuration suivent immédiatement le nouvel emplacement
    if ($ok) {
        etatGenerationConfiguration(true);
    }

    return $ok;
}


/**
 * Indique si la configuration JSON générée par l'application existe
 * (les DEUX fichiers : réglages et secrets). C'est le critère du
 * verrouillage de l'assistant de première installation : tant qu'elle
 * n'existe pas, c'est l'assistant qui guide l'utilisateur ; cette
 * fonction reste la référence unique de ce critère.
 *
 * @return bool True si parametres.json et secret.json existent, false sinon
 */
function configurationGenereeExiste(): bool
{
    return is_file(fichierJsonConfiguration('parametre'))
        && is_file(fichierJsonConfiguration('secret'));
}

/**
 * Compteur de génération du cache de configuration : incrémenté
 * à chaque écriture de configuration, il permet à configurationResolue()
 * de détecter que son cache statique doit être reconstruit — les fonctions
 * ne pouvant pas partager une même variable statique, elles partagent ce
 * compteur, fonction partagée jamais écrite deux fois.
 *
 * @param bool $incrementer true pour incrémenter la génération (invalidation),
 *                          false pour lire seulement la génération courante
 * @return int La génération courante (après incrément éventuel)
 */
function etatGenerationConfiguration(bool $incrementer = false): int
{
    static $generation = 0;

    if ($incrementer) {
        $generation++;
    }

    return $generation;
}

/**
 * Écrit (ou met à jour) la configuration du type demandé dans son fichier
 * JSON (parametres.json ou secret.json, dans le sous-répertoire
 * Configuration du stockage des données), en ÉCRITURE
 * ATOMIQUE via la fonction partagée de JsonUtils.php : fichier temporaire
 * + renommage (une écriture interrompue ne peut jamais corrompre le
 * fichier) et chmod 600 (documentation/Securite.md).
 *
 * Les valeurs fournies sont FILTRÉES par le catalogue du type (aucune clé
 * inconnue ne peut être injectée) et FUSIONNÉES avec la configuration
 * actuelle : seules les valeurs transmises sont modifiées, les autres
 * restent inchangées (les secrets non resaisis — mot de passe vide =
 * inchangé — ne sont jamais perdus).
 *
 * Le cache de lecture est invalidé : les valeurConfiguration() suivantes
 * reflètent immédiatement les nouvelles valeurs, sans recharger la page.
 *
 * La fonction n'écrit RIEN tant que le test correspondant n'a pas été
 * validé par l'appelant (assistant, page de réglages) — « impossible de
 * se verrouiller dehors avec une faute de frappe » est garanti par les
 * pages, pas par cette primitive d'écriture. Aucune valeur n'est
 * journalisée ici.
 *
 * @param string $type    'parametre' ou 'secret'
 * @param array  $valeurs Valeurs à écrire (clés du catalogue, seules les clés
 *                        transmises sont modifiées)
 * @return bool true si l'écriture a réussi, false sinon
 */
function enregistrerConfiguration(string $type, array $valeurs): bool
{
    // Fusion : configuration actuelle + valeurs transmises, filtrée par le
    // catalogue — aucune clé inconnue, aucune valeur implicite perdue
    $fusion = configurationResolue($type);

    foreach (catalogueConfiguration($type) as $nom => $defaut) {
        if (array_key_exists($nom, $valeurs)) {
            $fusion[$nom] = is_scalar($valeurs[$nom]) ? (string) $valeurs[$nom] : '';
        }
    }

    $chemin = fichierJsonConfiguration($type);

    // Secrets sans répertoire de stockage des données : aucune écriture possible
    if ($chemin === '') {
        return false;
    }

    // Le fichier des secrets vit dans le stockage des données : créer la racine
    // au besoin (l'assistant et la page de réglages l'ont déjà contrôlée)
    $dossier = dirname($chemin);
    if (!creerRepertoireSiAbsent($dossier)) {
        return false;
    }

    $ok = ecrireFichierJsonAtomique($chemin, $fusion);

    // Invalidation du cache de lecture : les valeurs écrites prennent
    // effet immédiatement
    etatGenerationConfiguration(true);

    return $ok;
}

/**
 * Écrit (ou met à jour) les réglages fonctionnels dans le sous-répertoire
 * Configuration du stockage des données : écriture atomique, fusion des
 * valeurs (page de réglages et assistant de première
 * installation).
 *
 * Si le répertoire de stockage des données (REPERTOIRE_DONNEES) CHANGE, le
 * fichier pointeur de private/ est réécrit le PREMIER, puis les fichiers
 * JSON existants (parametres.json et secret.json) sont DÉPLACÉS
 * du sous-répertoire Configuration de l'ANCIEN stockage
 * vers celui du nouveau — sinon toute la configuration deviendrait
 * introuvable. Le déplacement est journalisé (noms de fichiers seuls,
 * jamais de contenu).
 *
 * @param array $valeurs Paramètres à écrire (clés de catalogueParametres())
 * @return bool true si l'écriture a réussi, false sinon
 */
function enregistrerParametres(array $valeurs): bool
{
    // Racines AVANT écriture : l'ancienne lue du pointeur, la nouvelle
    // demandée par le formulaire (déjà normalisée par la validation serveur)
    $ancienneRacine = rtrim(repertoireDonnees(), '/');
    $nouvelleRacine = rtrim(str_replace('\\', '/', trim((string) ($valeurs['REPERTOIRE_DONNEES'] ?? $ancienneRacine))), '/');

    if ($nouvelleRacine !== '' && $nouvelleRacine !== $ancienneRacine) {
        // Changement du stockage : écrire le pointeur en premier (sans lui,
        // l'application ne saurait plus où trouver ses fichiers JSON)
        if (!enregistrerEmplacementDonnees($nouvelleRacine)) {
            journaliser('Changement du répertoire de stockage des données : écriture du fichier d\'emplacement impossible', 'ERREUR');
            return false;
        }

        // Déplacer les fichiers JSON existants
        // vers le sous-répertoire Configuration du nouveau stockage
        $ancienSousRepertoire = $ancienneRacine . '/Configuration/';
        $nouveauSousRepertoire = $nouvelleRacine . '/Configuration/';
        $deplaces = 0;

        foreach (array('parametres.json', 'secret.json') as $nomFichier) {
            if (is_file($ancienSousRepertoire . $nomFichier)) {
                if (@rename($ancienSousRepertoire . $nomFichier, $nouveauSousRepertoire . $nomFichier)) {
                    $deplaces++;
                } else {
                    journaliser('Changement du répertoire de stockage des données : déplacement d\'un fichier de configuration impossible', 'ERREUR');
                }
            }
        }

        if ($deplaces > 0) {
            journaliser('Changement du répertoire de stockage des données : ' . $deplaces . ' fichier(s) de configuration déplacé(s) dans le nouveau stockage');
        }
    }

    return enregistrerConfiguration('parametre', $valeurs);
}

?>
