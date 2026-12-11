<?php

/**
 * =====================================================================
 *  JournalUtils.php - Utilitaires de journalisation de l'application
 *
 *  Système de log partagé : chaque action significative (importation des
 *  données, sauvegarde des paramètres, erreurs) est écrite dans un fichier
 *  de journal mensuel au lieu d'être affichée à l'écran. L'écran ne
 *  conserve que le bilan résumé ; le détail complet est dans le journal.
 *
 *  Principe :
 *  - un fichier de journal par MOIS : une nouvelle page est ouverte le 1er
 *    jour du mois (fichier journal-AAAA-MM.log, créé à la première écriture
 *    du mois) — aucune suppression automatique, donc aucune durée de
 *    rétention à gérer : le journal reste consultable intégralement
 *  - le journal est rangé dans le sous-répertoire IMPOSÉ Journal du stockage
 *    des données (paramètre REPERTOIRE_DONNEES, ConfigurationUtils.php :
 *    un seul répertoire à renseigner pour tout).
 *    Tant que ce stockage n'est pas renseigné, journaliser() n'écrit nulle part
 *    et la page d'index bloque toute action (message explicite, cf. Index_script.php)
 *  - OPTION D'ACTIVATION : le paramètre JOURNAL_ACTIF
 *    ('YES'/'NO') permet de couper le
 *    journal sans le déconfigurer — quand elle vaut 'NO', journaliser()
 *    n'écrit RIEN (ni les erreurs : c'est la définition d'un interrupteur)
 *    mais les actions restent autorisées, sans autre réglage exigé.
 *    Quand elle vaut 'YES', DEUX réglages deviennent IMPÉRATIFS : le
 *    niveau de détails (JOURNAL_NIVEAU) et stockage des données
 *    (paramètre JOURNAL_NIVEAU, 'DEBUG' ou 'STANDARD') — tant que l'un des
 *    deux manque, la page d'index bloque toute action, comme le garde-fou
 *    sur le répertoire vide
 *  - chaque entrée est horodatée et préfixée par son niveau —
 *    DEBUG (détail fin : motif exact d'un échec, paramètre utilisé),
 *    INFO (actions et résultats) ou ERREUR (échecs, piège global) :
 *    [AAAA-MM-JJ HH:MM:SS] [NIVEAU] message
 *  - NIVEAU DE DÉTAILS : le paramètre JOURNAL_NIVEAU règle la
 *    verbosité — 'DEBUG' écrit tout (y compris les entrées DEBUG), 'STANDARD'
 *    n'écrit que les entrées INFO et ERREUR (les entrées DEBUG sont ignorées)
 *  - le répertoire du journal est créé au besoin à la première écriture
 *
 *  Fonctions disponibles :
 *  - journalActif()            : Indique si le journal est activé (JOURNAL_ACTIF != 'NO')
 *  - journalNiveauDetails()    : Niveau de détails demandé ('DEBUG' ou 'STANDARD', '' si invalide/absent)
 *  - journalConfigure()        : Indique si le journal est utilisable (répertoire + niveau renseignés,
 *                              ou journal coupé par JOURNAL_ACTIF = 'NO')
 *  - compacterRequeteSql()     : Compaction d'une requête SQL sur une ligne (traçage DEBUG lisible)
 *  - messageJournalNonConfigure() : Message explicite affiché/poussé si un réglage impératif manque
 *  - journaliser()             : Écrit une entrée horodatée dans le journal du mois
 * =====================================================================
 */

// Chargeur de configuration : la totalité du journal lit ses réglages
// (activation, niveau, répertoire) via les fonctions partagées de
// ConfigurationUtils.php, jamais par des constantes ou des
// variables globales
include_once __DIR__ . '/ConfigurationUtils.php';
// Opérations fichiers partagées : création du répertoire du journal
include_once __DIR__ . '/FichiersUtils.php';

/**
 * Indique si le journal est utilisable : la réponse dépend de
 * l'option d'activation.
 * - JOURNAL_ACTIF = 'NO' : la journalisation est coupée volontairement, les
 *   actions sont autorisées (true) — aucun réglage n'est exigé ;
 * - JOURNAL_ACTIF = 'YES' (défaut) : DEUX réglages sont IMPÉRATIFS — le
 *   stockage des données (REPERTOIRE_DONNEES, garde-fou impératif) et le niveau de détails (JOURNAL_NIVEAU, 'DEBUG' ou
 *   'STANDARD'). Tant que l'un des deux manque, aucune action n'est
 *   autorisée — la page d'index affiche un message explicite et bloque ses
 *   formulaires, et les opérations lancées autrement (POST direct) sont
 *   refusées côté serveur.
 *
 * @return bool True si les actions sont autorisées, false sinon
 */
function journalConfigure(): bool
{
    // Journal coupé volontairement : rien n'est exigé, les actions passent
    if (!journalActif()) {
        return true;
    }

    // Journal demandé : répertoire ET niveau de détails impératifs
    // Sous-répertoire imposé Journal du stockage des données : chemin construit
    // par la fonction universelle cheminFichierStockage() (StockageUtils.php)
    return cheminFichierStockage('Journal') !== '' && journalNiveauDetails() !== '';
}

/**
 * Retourne le niveau de détails de journalisation demandé :
 * le paramètre JOURNAL_NIVEAU du chargeur de configuration
 * vaut 'DEBUG' (tout écrire, y compris les entrées DEBUG) ou 'STANDARD'
 * (uniquement INFO et ERREUR). Toute autre valeur est INVALIDE : le
 * réglage est impératif quand la journalisation est demandée.
 *
 * @return string 'DEBUG', 'STANDARD', ou '' si le réglage est invalide/absent
 */
function journalNiveauDetails(): string
{
    $valeur = strtoupper(trim(valeurConfiguration('parametre', 'JOURNAL_NIVEAU')));
    return in_array($valeur, array('DEBUG', 'STANDARD'), true) ? $valeur : '';
}

/**
 * Retourne le message explicite à afficher quand la journalisation est
 * demandée mais incomplètement configurée : fonction partagée
 * par la page d'index (message bloquant) et par les garde-fous des opérations
 * (bilan d'erreur du flux). Le message liste les réglages impératifs manquants.
 *
 * @return string Le message explicite destiné à l'utilisateur
 */
function messageJournalNonConfigure(): string
{
    // Réglages impératifs manquants : le message cite précisément chacun d'eux
    $manquants = array();
    if (cheminFichierStockage('Journal') === '') {
        $manquants[] = 'le répertoire de stockage des données (paramètre REPERTOIRE_DONNEES), dans lequel le journal est rangé';
    }
    if (journalNiveauDetails() === '') {
        $manquants[] = "le niveau de détails journalisés (paramètre JOURNAL_NIVEAU, 'DEBUG' ou 'STANDARD')";
    }

    // Cas de repli : la fonction est appelée sans réglage manquant (ne devrait
    // pas se produire — le garde-fou ne bloque que sur ce cas ci-dessus)
    if (empty($manquants)) {
        $manquants[] = 'la configuration du journal';
    }

    return 'La journalisation est demandée (JOURNAL_ACTIF = \'YES\') mais '
        . implode(' et ', $manquants)
        . ' n\'est pas renseigné dans la configuration '
        . '(chargeur de configuration ConfigurationUtils.php) : '
        . 'toute action est bloquée tant que le journal n\'est pas complètement configuré.';
}

/**
 * Indique si le journal est activé : le paramètre JOURNAL_ACTIF
 * ('YES'/'NO') du chargeur de configuration permet de couper le journal sans le
 * déconfigurer. Quand elle vaut 'NO', journaliser() n'écrit RIEN — pas même
 * les erreurs — mais les actions restent autorisées et aucun réglage n'est
 * exigé (le garde-fou des réglages impératifs ne s'applique qu'au journal
 * demandé, jamais à cette option de coupure).
 *
 * Convention des autres options de l'application (GARDER_FICHIERS, etc.) :
 * toute valeur autre que 'NO' (paramètre absent, 'YES'...) active le journal.
 *
 * @return bool True si le journal écrit, false s'il est coupé par l'option
 */
function journalActif(): bool
{
    // Paramètre absent (installation sans configuration) : le journal reste
    // actif (défaut du chargeur), l'option est une coupure volontaire et explicite
    return strtoupper(trim(valeurConfiguration('parametre', 'JOURNAL_ACTIF'))) !== 'NO';
}

/**
 * Compacte une requête SQL sur une seule ligne : fonction
 * partagée par le traçage DEBUG de toutes les requêtes exécutées (graphes,
 * import en base) et par le traçage ERREUR de DatabaseUtils.php — les
 * requêtes écrites en dur étant multi-lignes, elles seraient illisibles
 * dans le journal sans cette normalisation (espaces multiples compactés,
 * blancs de début/fin retirés).
 *
 * @param string $requete La requête SQL à compacter
 * @return string La requête compactée sur une ligne
 */
function compacterRequeteSql(string $requete): string
{
    return trim(preg_replace('/\s+/', ' ', $requete));
}

/**
 * Écrit une entrée horodatée dans le fichier de journal du jour.
 *
 * Si le stockage des données n'est pas renseigné (paramètre REPERTOIRE_DONNEES
 * absent ou vide dans la configuration), aucune écriture n'est possible :
 * l'appel est ignoré — la page d'index a déjà bloqué toute action (cf.
 * journalConfigure() / Index_script.php).
 *
 * Si le journal est coupé par l'option JOURNAL_ACTIF = 'NO',
 * l'appel est également ignoré — les actions, elles, restent autorisées.
 * Si le niveau de détails est 'STANDARD', les entrées DEBUG
 * sont ignorées — seules les entrées INFO et ERREUR sont écrites.
 *
 * L'écriture est silencieuse (opérateur @) : une défaillance du journal
 * (répertoire non accessible, disque plein...) ne doit jamais interrompre
 * l'opération en cours, elle ne fait que perdre la trace.
 *
 * @param string $message Le message à journaliser (action, événement, erreur)
 * @param string $niveau  Le niveau de l'entrée : 'INFO' (défaut), 'DEBUG'
 *                       (détail fin : motif exact d'un échec) ou 'ERREUR'
 * @return void
 */
function journaliser(string $message, string $niveau = 'INFO'): void
{
    // Journal coupé par l'option JOURNAL_ACTIF = 'NO' : aucune
    // écriture, même pas les erreurs (interrupteur volontaire et total)
    if (!journalActif()) {
        return;
    }

    // Niveau de détails 'STANDARD' : les entrées DEBUG sont
    // ignorées, seul le niveau de détails 'DEBUG' les écrit
    if ($niveau === 'DEBUG' && journalNiveauDetails() !== 'DEBUG') {
        return;
    }

    // Journal non configuré : aucune écriture possible (la page d'index
    // bloque déjà toutes les actions)
    // Sous-répertoire imposé Journal du stockage des données (fonction
    // universelle cheminFichierStockage(), StockageUtils.php)
    $repertoire = cheminFichierStockage('Journal');
    if ($repertoire === '') {
        return;
    }

    // Création du répertoire du journal si nécessaire (première écriture,
    // fonction partagée creerRepertoireSiAbsent(), permissions 0770)
    @creerRepertoireSiAbsent($repertoire);

    // Ligne au format : [AAAA-MM-JJ HH:MM:SS] [NIVEAU] message
    $ligne = '[' . date('Y-m-d H:i:s') . '] [' . $niveau . '] ' . $message . PHP_EOL;

    // Ajout en fin de fichier du MOIS courant (FILE_APPEND), verrouillé pour
    // éviter l'entrelacement de deux écritures simultanées (deux onglets, par
    // exemple) : au 1er jour du mois, date('Y-m') change et la nouvelle page
    // de journal (journal-AAAA-MM.log) est créée à la première écriture
    @file_put_contents(
        $repertoire . 'journal-' . date('Y-m') . '.log',
        $ligne,
        FILE_APPEND | LOCK_EX
    );
}

/**
 * Installe le piège global d'erreurs de l'application : un maximum
 * de choses sont historisées dans le journal, y compris ce qui casse AVANT les
 * bilans métier. Trois mécanismes sont installés :
 * - set_error_handler : chaque erreur PHP (notice, warning, erreur) est tracée
 *   au niveau ERREUR, sans modifier le comportement normal de PHP (le handler
 *   retourne false : l'affichage / la configuration PHP restent inchangés) ;
 * - set_exception_handler : chaque exception non attrapée est tracée au niveau
 *   ERREUR (classe, message, fichier:ligne) ; PHP interrompt ensuite le script
 *   normalement ;
 * - register_shutdown_function : les erreurs fatales (E_ERROR, E_PARSE,
 *   E_CORE_ERROR, E_COMPILE_ERROR), qui échappent aux deux handlers précédents,
 *   sont tracées au niveau ERREUR à l'extinction du script.
 *
 * La fonction est IDEMPOTENTE (appel répété sans effet) et installée
 * automatiquement à la fin de ce fichier : chaque point d'entrée qui inclut
 * JournalUtils.php (index, importations, sauvegardes, graphes) est ainsi
 * protégé sans avoir à l'appeler explicitement. Si le journal n'est pas
 * configuré, journaliser() est sans effet : rien n'est écrit, les handlers
 * restent actifs sans conséquence.
 *
 * @return void
 */
function installerJournalErreurs(): void
{
    // Anti-doublon : les set_*_handler remplacent le handler précédent, il ne
    // faut donc installer le piège qu'une seule fois
    static $deja_installe = false;

    if ($deja_installe) {
        return;
    }

    $deja_installe = true;

    // Piège des erreurs PHP : notices, warnings, erreurs utilisateur...
    set_error_handler(function ($niveau, $message, $fichier, $ligne): bool {

        // Ignorer les erreurs volontairement masquées (opérateur @, niveau de
        // error_reporting) : journaliser() lui-même utilise @file_put_contents,
        // les tracer créerait une récursion inutile
        if (!(error_reporting() & $niveau)) {
            return false;
        }

        // Libellé du niveau d'erreur pour une lecture directe du journal
        $libelles = array(
            E_WARNING            => 'E_WARNING',
            E_NOTICE             => 'E_NOTICE',
            E_USER_ERROR         => 'E_USER_ERROR',
            E_USER_WARNING       => 'E_USER_WARNING',
            E_USER_NOTICE        => 'E_USER_NOTICE',
            E_DEPRECATED         => 'E_DEPRECATED',
            E_USER_DEPRECATED    => 'E_USER_DEPRECATED',
            E_RECOVERABLE_ERROR  => 'E_RECOVERABLE_ERROR',
        );
        $libelle = $libelles[$niveau] ?? ('ERREUR_' . $niveau);

        // Trace : libellé, message, fichier et ligne (basename pour rester lisible)
        journaliser('Erreur PHP [' . $libelle . '] : ' . $message . ' — '
            . basename((string) $fichier) . ':' . $ligne, 'ERREUR');

        // Retour false : PHP poursuit son comportement habituel (affichage
        // selon display_errors, arrêt pour les erreurs fatales)
        return false;
    });

    // Piège des exceptions non attrapées : toute exception qui remonte jusqu'à
    // PHP sans try/catch est tracée avant l'interruption du script
    set_exception_handler(function (Throwable $exception): void {
        journaliser('Exception non attrapée [' . get_class($exception) . '] : '
            . $exception->getMessage() . ' — ' . basename($exception->getFile())
            . ':' . $exception->getLine(), 'ERREUR');

        // Message court à l'écran : sans cela, l'utilisateur verrait une page
        // blanche (le handler remplace l'affichage par défaut de PHP)
        echo '<p>Erreur : ' . htmlspecialchars($exception->getMessage()) . '</p>';
    });

    // Piège des erreurs fatales : E_ERROR / E_PARSE etc. n'exécutent ni le
    // handler d'erreur ni celui d'exception, seul le shutdown les voit
    register_shutdown_function(function (): void {

        // Dernière erreur du script : journalisée uniquement si fatale (les
        // erreurs non fatales ont déjà été tracées par le handler d'erreurs)
        $derniere = error_get_last();

        if ($derniere !== null
            && in_array($derniere['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
            journaliser('Erreur fatale : ' . $derniere['message'] . ' — '
                . basename((string) $derniere['file']) . ':' . $derniere['line'], 'ERREUR');
        }
    });
}

// Installation automatique du piège au chargement du fichier : un seul "include
// once" par exécution (garanti par le nom de fichier), donc une seule installation
installerJournalErreurs();

?>
