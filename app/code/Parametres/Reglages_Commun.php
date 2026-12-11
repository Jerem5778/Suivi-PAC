<?php

/**
 * =====================================================================
 *  Reglages_Commun.php - Utilitaires partagés des pages de configuration
 *  (assistant de première installation et page de réglages)
 *
 *  Ce fichier ne sert qu'aux DEUX pages du répertoire
 *  Parametres/ — une seule fonctionnalité — il vit donc dans son
 *  répertoire dédié et non dans Utils/, réservé aux fonctions partagées
 *  entre plusieurs fonctionnalités.
 *
 *  Ce fichier centralise TOUT ce qui est commun à l'assistant de première
 *  installation (Assistant_Installation.php) et à la page de réglages
 *  (Page_Reglages.php) : la description des champs (une seule source,
 *  utilisée pour le rendu ET la validation), la validation serveur des
 *  saisies (types, enums, répertoires contrôlés côté serveur, jamais
 *  seulement côté navigateur), les tests de connexion RÉELS (IMAP, MySQL,
 *  OZW672 — on ne sauvegarde que si tout fonctionne) et le rendu HTML des
 *  champs du formulaire (aucun rendu dupliqué entre les deux pages).
 *
 *  Règles de sécurité :
 *  - les messages d'erreur ne citent que le NOM du paramètre concerné,
 *    jamais sa valeur ;
 *  - les messages de validation sont affichés à l'utilisateur, jamais
 *    journalisés avec leur valeur ;
 *  - les tests de connexion n'écrivent leur détail que sur la page (l'auteur
 *    de la saisie connaît déjà ce qu'il vient de taper) ; le journal ne
 *    reçoit que le nom du service testé et le résultat.
 *
 *  Fonctions disponibles :
 *  - decrireReglages()            : Description des sections et champs de réglage
 *  - decrireIdentifiants()        : Description des trois services à identifiants
 *  - lireSaisiesReglages()        : Lecture des saisies POST des champs de réglage
 *  - lireSaisiesSecrets()         : Lecture des saisies POST des identifiants
 *  - normaliserRepertoireConfiguration() : Normalisation d'un chemin de répertoire
 *  - repertoireAccessible()      : Répertoire existant en écriture, ou créable
 *  - validerSaisiesReglages()     : Validation serveur complète des saisies
 *  - renduChampReglage()          : HTML d'un champ du formulaire de réglage
 *  - renduSectionReglages()       : HTML d'une section (fieldset) du formulaire
 *  - testerConnexionImapConfiguration()   : Test réel de connexion IMAP
 *  - testerConnexionMysqlConfiguration() : Test réel de connexion MySQL
 *  - testerConnexionOzw672Configuration() : Test réel d'authentification OZW672
 * =====================================================================
 */

// Chargeur de configuration : lecture des valeurs actuelles
include_once __DIR__ . '/../Utils/ConfigurationUtils.php';
// Client API OZW672 partagé : le test de connexion réutilise la requête
// authentifiée de l'application (requeteGetOzw672 / reussiteReponseOzw672),
// jamais une copie
include_once __DIR__ . '/../Utils/OzwApiUtils.php';
// Fonctions IMAP partagées : le motif d'erreur lisible des tests passe par
// messageErreurImap() (ImapUtils.php), jamais une copie de imap_last_error()
include_once __DIR__ . '/../Utils/ImapUtils.php';
// Fonctions MySQL partagées : le test de connexion réel réutilise
// ouvrirConnexionMySQL()/fermerConnexionMySQL(), jamais une copie de mysqli_connect()
include_once __DIR__ . '/../Utils/DatabaseUtils.php';
// Opérations fichiers partagées : création de répertoire (repertoireAccessible())
include_once __DIR__ . '/../Utils/FichiersUtils.php';
// Lecture des paramètres POST partagée : valeurPost()
include_once __DIR__ . '/../Utils/RequeteUtils.php';
// Journalisation : les actions des pages (validation, tests, écritures)
// sont historisées
include_once __DIR__ . '/../Utils/JournalUtils.php';

/**
 * Description centralisée des réglages fonctionnels : LA source unique des
 * champs des pages de configuration (rendu, validation, messages). Chaque
 * champ décrit son libellé, son type ('texte', 'enum' ou 'rept' pour un
 * répertoire contrôlé), son caractère requis, ses options (enum) et une
 * aide de saisie. Les secrets (identifiants et mots de passe) sont décrits
 * à part (decrireIdentifiants()) : la frontière secret / réglages reste
 * visible jusque dans les structures de données.
 *
 * Types :
 * - 'texte' : texte simple ;
 * - 'enum'  : choix fermé parmi 'options' ;
 * - 'port'  : numéro de port (contrôle numérique côté serveur) ;
 * - 'rept'  : chemin de répertoire — normalisé (séparateur « / » final) et
 *             contrôlé côté serveur (existence en écriture ou créabilité).
 *
 * @return array Sections (clé => titre + champs), chaque champ étant
 *               décrit par libellé, type, requis, options et aide
 */
function decrireReglages(): array
{
    return array(
        'imap' => array(
            'titre' => 'Boîte de réception (serveur IMAP)',
            'champs' => array(
                'SERVEUR_IMAP' => array(
                    'libelle' => 'Serveur IMAP',
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Hôte du serveur IMAP de votre boîte de réception — exemples : imap.gmail.com (Gmail), outlook.office365.com (Outlook), ssl0.ovh.net (OVH)',
                ),
                'PORT_IMAP' => array(
                    'libelle' => 'Port IMAP',
                    'type' => 'port', 'requis' => true,
                    'aide' => 'Numéro de port du serveur IMAP — 993 chez la plupart des fournisseurs',
                ),
                'OBJET_FILTRE' => array(
                    'libelle' => "Objet (sujet) des mails du webserver",
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Seuls les mails portant cet objet sont importés',
                ),
                'EXPEDITEUR_ADRESSE' => array(
                    'libelle' => 'Adresse d\'expédition du webserver (facultatif)',
                    'type' => 'texte', 'requis' => false,
                    'aide' => 'Vide : le contrôle d\'expéditeur est désactivé (tous les mails au bon objet sont traités)',
                ),
            ),
        ),
        'mails' => array(
            'titre' => 'Tri et destination des mails',
            'champs' => array(
                'GARDER_MAILS_TRAITES' => array(
                    'libelle' => 'Garder les mails traités ?',
                    'type' => 'enum', 'requis' => true, 'options' => array('YES' => 'YES (dossier de tri)', 'NO' => 'NO (corbeille)'),
                    'aide' => 'YES : déplacé vers le dossier/label de tri ; NO : déplacé vers la corbeille',
                ),
                'GARDER_MAILS_INVALIDES' => array(
                    'libelle' => 'Garder les mails invalides (sans pièce jointe CSV) ?',
                    'type' => 'enum', 'requis' => true, 'options' => array('YES' => 'YES (dossier de tri)', 'NO' => 'NO (corbeille)'),
                    'aide' => 'YES : déplacé vers le dossier/label de tri ; NO : déplacé vers la corbeille',
                ),
                'CORBEILLE_IMAP' => array(
                    'libelle' => 'Dossier corbeille IMAP',
                    'type' => 'texte', 'requis' => false,
                    'aide' => "Exigé si un « garder » vaut NO — nom du dossier corbeille selon le fournisseur et la langue du compte : [Gmail]/Corbeille, [Gmail]/Trash, Deleted...",
                ),
                'LABEL_TRAITES' => array(
                    'libelle' => 'Dossier/label des mails traités',
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Créé automatiquement sur la messagerie (ex : PAC-Traites)',
                ),
                'LABEL_INVALIDES' => array(
                    'libelle' => 'Dossier/label des mails invalides',
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Créé automatiquement sur la messagerie (ex : PAC-Invalides)',
                ),
            ),
        ),
        'csv' => array(
            'titre' => 'Stockage des données',
            'champs' => array(
                'REPERTOIRE_DONNEES' => array(
                    'libelle' => 'Répertoire de stockage des données',
                    'type' => 'rept', 'requis' => true,
                    'aide' => 'Exemple : C:/Exemple/Donnees/ — l\'application y range elle-même toutes ses données, y compris les fichiers de configuration (sous-répertoires créés automatiquement)',
                ),
                'GARDER_FICHIERS' => array(
                    'libelle' => 'Garder les fichiers CSV après import ?',
                    'type' => 'enum', 'requis' => true, 'options' => array('YES' => 'YES (déplacés dans Traites)', 'NO' => 'NO (supprimés)'),
                ),
            ),
        ),
        'mysql' => array(
            'titre' => 'Base de données MySQL',
            'champs' => array(
                'HOST' => array(
                    'libelle' => 'Nom d\'hôte du serveur MySQL',
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Exemple : localhost (installation locale) ou l\'adresse IP du serveur (installation en client/serveur)',
                ),
                'DB' => array(
                    'libelle' => 'Nom de la base de données',
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Exemple : tendancespac',
                ),
                'TABLE' => array(
                    'libelle' => 'Nom de la table des tendances',
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Exemple : donnees',
                ),
            ),
        ),
        'ozw672' => array(
            'titre' => 'Serveur web OZW672 (sauvegarde des paramètres)',
            'champs' => array(
                'OZW672_IP' => array(
                    'libelle' => 'Adresse IP du webserver sur le réseau local',
                    'type' => 'texte', 'requis' => true,
                    'aide' => 'Exemple : 192.168.1.50',
                ),
            ),
        ),
        'journal' => array(
            'titre' => 'Journal de l\'application',
            'champs' => array(
                'JOURNAL_ACTIF' => array(
                    'libelle' => 'Utiliser la journalisation ?',
                    'type' => 'enum', 'requis' => true, 'options' => array('YES' => 'YES (tout est tracé)', 'NO' => 'NO (rien d\'écrit)'),
                ),
                'JOURNAL_NIVEAU' => array(
                    'libelle' => 'Niveau de détails journalisés',
                    'type' => 'enum', 'requis' => true, 'options' => array('DEBUG' => 'DEBUG (tout écrire)', 'STANDARD' => 'STANDARD (INFO et ERREUR)'),
                ),
                // Le journal est rangé dans le sous-répertoire IMPOSÉ Journal du
                // stockage des données (REPERTOIRE_DONNEES, déjà saisi dans la
                // section « Stockage des données ») : aucun répertoire à saisir ici
            ),
        ),
    );
}

/**
 * Description centralisée des services à identifiants :
 * chaque service expose un champ identifiant et un champ mot de passe —
 * TOUS DEUX en écriture seule (aucune valeur jamais renvoyée au navigateur,
 * vide = inchangé sur la page de réglages). Chaque
 * couple est RENDU DANS LA SECTION THÉMATIQUE DE SON SERVICE (clé 'section',
 * correspondant à une clé de decrireReglages()) : les champs d'un même thème
 * sont regroupés, sans section séparée « Identifiants des connexions ».
 *
 * @return array Services (clé => libellé + section + noms des champs
 *               identifiant/mot de passe)
 */
function decrireIdentifiants(): array
{
    return array(
        'imap' => array(
            'libelle' => 'Boîte de réception IMAP',
            'section' => 'imap',
            'identifiant' => 'COMPTE_MAIL',
            'motdepasse' => 'MOT_DE_PASSE_MAIL',
        ),
        'mysql' => array(
            'libelle' => 'Base de données MySQL',
            'section' => 'mysql',
            'identifiant' => 'MYSQL_UTILISATEUR',
            'motdepasse' => 'MYSQL_MOTDEPASSE',
        ),
        'ozw672' => array(
            'libelle' => 'Serveur web OZW672',
            'section' => 'ozw672',
            'identifiant' => 'OZW672_UTILISATEUR',
            'motdepasse' => 'OZW672_MOTDEPASSE',
        ),
    );
}

/**
 * Lit les saisies POST des champs de réglage décrits par decrireReglages() :
 * les champs du formulaire portent le nom « champ_NOM ». Retourne un tableau
 * NOM => texte brut (trim) ; les champs absents du POST valent ''.
 *
 * @return array Saisies lues (clé = nom du paramètre, valeur = texte brut)
 */
function lireSaisiesReglages(): array
{
    $saisies = array();

    foreach (decrireReglages() as $section) {
        foreach ($section['champs'] as $nom => $champ) {
            $saisies[$nom] = valeurPost('champ_' . $nom, '');
        }
    }

    return $saisies;
}

/**
 * Lit les saisies POST des identifiants de connexion décrits par
 * decrireIdentifiants() : les champs du formulaire portent le nom
 * « secret_NOM » (identifiant et mot de passe de chaque service).
 * Retourne un tableau NOM => texte brut (trim) ; les champs absents du
 * POST valent ''. Fonction partagée : l'assistant de première
 * installation et la page de réglages l'appellent tous les deux, chacun
 * décide ensuite du sens d'un champ vide (requis / « inchangé »).
 *
 * @return array Saisies lues (clé = nom du secret, valeur = texte brut)
 */
function lireSaisiesSecrets(): array
{
    $saisies = array();

    foreach (decrireIdentifiants() as $service => $description) {
        $saisies[$description['identifiant']] = valeurPost('secret_' . $description['identifiant'], '');
        $saisies[$description['motdepasse']] = valeurPost('secret_' . $description['motdepasse'], '');
    }

    return $saisies;
}

/**
 * Normalise un chemin de répertoire saisi : séparateurs Unix, un seul
 * « / » final — quel que soit le style de saisie (C:/Exemple/Journal,
 * C:\Exemple\Journal...). Un chemin vide reste vide (paramètre non
 * renseigné) : la fonction ne décide JAMAIS d'une valeur par défaut.
 *
 * @param string $chemin Le chemin saisi
 * @return string Le chemin normalisé ('' si la saisie est vide)
 */
function normaliserRepertoireConfiguration(string $chemin): string
{
    if (trim($chemin) === '') {
        return '';
    }

    return rtrim(str_replace('\\', '/', trim($chemin)), '/') . '/';
}

/**
 * Contrôle côté serveur d'un répertoire de configuration (jamais filtré
 * seulement côté navigateur) : le répertoire doit exister en ÉCRITURE,
 * ou pouvoir être créé. Le contrôle est RÉEL (pas seulement la lecture
 * d'attributs) : is_writable() est peu fiable sous Windows, notamment sur
 * les dossiers synchronisés (Google Drive, OneDrive...) signalés « non
 * accessibles en écriture » alors qu'ils le sont — un fichier témoin est
 * donc réellement créé puis supprimé dans le répertoire existant ; un
 * répertoire absent est réellement créé (l'application le recrée de
 * toute façon à l'écriture, comme elle le fait déjà pour les CSV et le
 * journal).
 *
 * @param string $repertoire Le répertoire normalisé (séparateur « / » final)
 * @return bool True si le répertoire est utilisable ou créable, false sinon
 */
function repertoireAccessible(string $repertoire): bool
{
    $repertoire = rtrim($repertoire, '/');

    if ($repertoire === '') {
        return false;
    }

    // Répertoire existant : création puis suppression d'un fichier témoin —
    // le seul test fiable sur tous les systèmes de fichiers
    if (is_dir($repertoire)) {
        $temoin = $repertoire . '/.test_ecriture_pac_' . bin2hex(random_bytes(4));
        $ressource = @fopen($temoin, 'a');

        if ($ressource === false) {
            return false;
        }

        fclose($ressource);
        @unlink($temoin);

        return true;
    }

    // Répertoire absent : tenter réellement sa création (récursive) — un
    // fichier à la place d'un ancêtre la fait échouer, comme il faut ; le
    // répertoire créé sera utilisé tel quel par l'application
    return creerRepertoireSiAbsent($repertoire);
}

/**
 * Validation serveur complète des saisies : types, enums,
 * chemins contrôlés côté serveur. Les saisies sont normalisées au passage
 * (répertoires : séparateur « / » final) ; les messages d'erreur ne
 * citent que le NOM du paramètre concerné, jamais la valeur saisie.
 *
 * Contrôles croisés liés aux règles existantes :
 * - corbeille exigée si un « garder les mails » vaut NO ;
 * - niveau du journal exigé si JOURNAL_ACTIF vaut YES (le stockage, lui, est le répertoire de données)
 * ;
 * - répertoires : existence en écriture ou créabilité (repertoireAccessible()).
 *
 * @param array $saisies Saisies lues (lireSaisiesReglages())
 * @return array Tableau avec deux clés : 'erreurs' (liste de messages,
 *               vide si tout est valide) et 'valeurs' (saisies normalisées)
 */
function validerSaisiesReglages(array $saisies): array
{
    $erreurs = array();
    $valeurs = array();

    // Contrôle de chaque champ décrit : requis, enum, répertoire accessible
    foreach (decrireReglages() as $section) {
        foreach ($section['champs'] as $nom => $champ) {
            $valeur = trim((string) ($saisies[$nom] ?? ''));

            if ($champ['type'] === 'rept') {
                $valeur = normaliserRepertoireConfiguration($valeur);
            }

            if ($valeur === '' && $champ['requis']) {
                $erreurs[] = 'Le paramètre ' . $nom . ' est requis (' . $champ['libelle'] . ').';
                $valeurs[$nom] = $valeur;
                continue;
            }

            if ($champ['type'] === 'port' && $valeur !== '' && !ctype_digit($valeur)) {
                $erreurs[] = 'Le paramètre ' . $nom . ' doit être un numéro de port.';
            }

            if ($champ['type'] === 'enum' && $valeur !== '' && !array_key_exists($valeur, $champ['options'])) {
                $erreurs[] = 'Le paramètre ' . $nom . ' doit valoir : ' . implode(' ou ', array_keys($champ['options'])) . '.';
            }

            if ($champ['type'] === 'rept' && $valeur !== '' && !repertoireAccessible($valeur)) {
                $erreurs[] = 'Le paramètre ' . $nom . ' désigne un répertoire inexistant, non créable ou non accessible en écriture.';
            }

            $valeurs[$nom] = $valeur;
        }
    }

    // Corbeille exigée si un « garder les mails » vaut NO (règle de l'import)
    if (($valeurs['GARDER_MAILS_TRAITES'] === 'NO' || $valeurs['GARDER_MAILS_INVALIDES'] === 'NO')
        && ($valeurs['CORBEILLE_IMAP'] ?? '') === '') {
        $erreurs[] = "Le paramètre CORBEILLE_IMAP est requis quand un « garder les mails » vaut NO.";
    }

    // Journal demandé : niveau de détails impératif — le
    // stockage, lui, est le répertoire de données déjà contrôlé ci-dessus (le
    // journal y est rangé dans le sous-répertoire imposé Journal)
    if (($valeurs['JOURNAL_ACTIF'] ?? '') === 'YES') {
        if (($valeurs['JOURNAL_NIVEAU'] ?? '') === '') {
            $erreurs[] = "Le paramètre JOURNAL_NIVEAU est requis quand JOURNAL_ACTIF vaut YES.";
        }
    }

    return array('erreurs' => $erreurs, 'valeurs' => $valeurs);
}

/**
 * Valeurs à afficher dans le formulaire de réglage : saisies validées
 * en cas de POST en échec (elles reprennent ce que l'utilisateur vient de
 * taper, sans jamais les secrets), valeurs actuelles du chargeur de
 * configuration à l'ouverture. Fonction partagée par l'assistant et la
 * page de réglages, jamais écrite deux fois.
 *
 * @param array $saisiesValidees Saisies validées d'un POST (normalisées),
 *                               ou tableau vide à l'ouverture
 * @return array Valeurs à afficher (clé = nom du paramètre)
 */
function valeursAfficheesReglages(array $saisiesValidees): array
{
    if (!empty($saisiesValidees)) {
        return $saisiesValidees;
    }

    $valeurs = array();
    foreach (decrireReglages() as $section) {
        foreach ($section['champs'] as $nom => $champ) {
            $valeurs[$nom] = valeurConfiguration('parametre', $nom);
        }
    }

    return $valeurs;
}

/**
 * Rend le HTML d'un champ du formulaire de réglage, à partir de sa
 * description (decrireReglages()) et de sa valeur courante — fonction
 * partagée par l'assistant et la page de réglages, le rendu n'est jamais
 * écrit deux fois. Aucune valeur de SECRET ne transite ici : les champs
 * d'identifiants sont rendus par les pages avec les règles d'écriture
 * seule (aucune pré-remplissage).
 *
 * @param string $nom    Nom du paramètre
 * @param array  $champ  Description du champ (libellé, type, requis, options, aide)
 * @param string $valeur Valeur courante affichée (échappée ici)
 * @return string Le HTML du champ (paragraphe label + contrôle)
 */
function renduChampReglage(string $nom, array $champ, string $valeur): string
{
    $html = '<p class="Champ_Reglage">'
        . '<label for="champ_' . htmlspecialchars($nom) . '">'
        . htmlspecialchars($champ['libelle'])
        . ($champ['requis'] ? ' <span class="Requis">*</span>' : '')
        . '</label>';

    if ($champ['type'] === 'enum') {
        $html .= '<select name="champ_' . htmlspecialchars($nom) . '" id="champ_' . htmlspecialchars($nom) . '">';
        foreach ($champ['options'] as $cle => $libelle) {
            $html .= '<option value="' . htmlspecialchars($cle) . '"' . ($valeur === $cle ? ' selected="selected"' : '') . '>'
                . htmlspecialchars($libelle) . '</option>';
        }
        $html .= '</select>';
    } else {
        // La balise input est fermée AVANT tout affichage complémentaire : le
        // texte « répertoire » est un simple indicateur posé APRÈS le champ,
        // jamais dans la balise (sinon le navigateur affiche « répertoire /> »)
        $html .= '<input type="text" name="champ_' . htmlspecialchars($nom) . '" id="champ_' . htmlspecialchars($nom) . '"'
            . ' value="' . htmlspecialchars($valeur) . '"'
            . (($champ['type'] === 'port') ? ' size="8" maxlength="5"' : '')
            . ' />'
            . (($champ['type'] === 'rept') ? ' <span class="Type_Champ">répertoire</span>' : '');
    }

    if (!empty($champ['aide'])) {
        $html .= '<br /><span class="Aide_Champ">' . htmlspecialchars($champ['aide']) . '</span>';
    }

    return $html . '</p>';
}

/**
 * Rend le HTML des champs d'identifiants d'UN service, à l'intérieur de sa
 * section thématique (le couple
 * identifiant/mot de passe suit son thème, IMAP avec IMAP, MySQL avec
 * MySQL, OZW672 avec OZW672). Les champs restent en ÉCRITURE SEULE :
 * aucune valeur n'est jamais pré-remplie ni renvoyée au navigateur.
 * Sur la page de réglages ($requis = false), chaque champ porte l'indicateur
 * « configuré / non configuré » (valeurConfigurationRenseignee('secret', ...)) et vide = inchangé ;
 * dans l'assistant ($requis = true, première installation), les champs
 * sont marqués requis et doivent être complètement renseignés.
 *
 * @param string $cleSection Clé de la section (decrireReglages()) dont
 *                            rendre les identifiants
 * @param bool   $requis     True : champs requis (assistant, première
 *                            installation) ; false : vide = inchangé
 * @return string Le HTML des champs d'identifiants ('' si aucun service
 *               ne correspond à la section)
 */
function renduIdentifiantsSectionReglages(string $cleSection, bool $requis): string
{
    $html = '';

    foreach (decrireIdentifiants() as $description) {
        if ($description['section'] !== $cleSection) {
            continue;
        }

        // Aide commune aux identifiants de la section : sens du vide selon
        // la page (inchangé sur les réglages, requis dans l'assistant).
        // Classe Aide_Identifiants : séparation visuelle
        // du bloc identifiants / mots de passe du reste de la section
        $html .= '<p class="Aide_Champ Aide_Identifiants">' . ($requis
            ? 'Identifiants requis pour cette connexion.'
            : 'Identifiant ou mot de passe vide = inchangé.') . '</p>';

        $html .= '<p class="Champ_Reglage"><label for="secret_' . htmlspecialchars($description['identifiant']) . '">' . htmlspecialchars($description['libelle']) . ' — identifiant'
            . ($requis ? ' <span class="Requis">*</span>' : '') . '</label>'
            . ($requis ? '' : (valeurConfigurationRenseignee('secret', $description['identifiant']) ? '<span class="Secret_Configure">configuré</span>' : '<span class="Secret_Non_Configure">non configuré</span>'))
            . '<input type="text" name="secret_' . htmlspecialchars($description['identifiant']) . '" id="secret_' . htmlspecialchars($description['identifiant']) . '" value="" autocomplete="off" />'
            . '</p>';

        $html .= '<p class="Champ_Reglage"><label for="secret_' . htmlspecialchars($description['motdepasse']) . '">' . htmlspecialchars($description['libelle']) . ' — mot de passe'
            . ($requis ? ' <span class="Requis">*</span>' : '') . '</label>'
            . ($requis ? '' : (valeurConfigurationRenseignee('secret', $description['motdepasse']) ? '<span class="Secret_Configure">configuré</span>' : '<span class="Secret_Non_Configure">non configuré</span>'))
            . '<input type="password" name="secret_' . htmlspecialchars($description['motdepasse']) . '" id="secret_' . htmlspecialchars($description['motdepasse']) . '" value="" autocomplete="new-password" />'
            . '</p>';
    }

    return $html;
}

/**
 * Rend le HTML d'une section complète du formulaire de réglage : un
 * fieldset avec son titre, un champ par entrée de 'champs' (rendus par
 * renduChampReglage(), fonction partagée), valeurs courantes fournies
 * par l'appelant (configuration en place pour la page de réglages,
 * saisie validée ou valeurs courantes pour l'assistant).
 * si la section porte les identifiants d'un service (clé 'section' de
 * decrireIdentifiants()), leurs champs en écriture seule sont rendus
 * DANS le même fieldset — les champs d'un même thème sont regroupés.
 *
 * @param array  $section       Description de la section (titre + champs)
 * @param array  $valeurs       Valeurs à afficher (clé = nom du paramètre)
 * @param string $cleSection    Clé de la section ('' : aucun identifiant à rendre)
 * @param bool   $identifiantsRequis True : identifiants requis (assistant) ;
 *                              false : vide = inchangé (page de réglages)
 * @return string Le HTML du fieldset complet
 */
function renduSectionReglages(array $section, array $valeurs, string $cleSection = '', bool $identifiantsRequis = false): string
{
    $html = '<fieldset class="Section_Reglage"><legend>' . htmlspecialchars($section['titre']) . '</legend>';

    foreach ($section['champs'] as $nom => $champ) {
        $html .= renduChampReglage($nom, $champ, (string) ($valeurs[$nom] ?? ''));
    }

    // Champs d'identifiants du service de la section, en écriture seule
    if ($cleSection !== '') {
        $html .= renduIdentifiantsSectionReglages($cleSection, $identifiantsRequis);
    }

    return $html . '</fieldset>';
}

/**
 * Test RÉEL de connexion IMAP : la connexion est tentée avec
 * les valeurs saisies, exactement comme le fera l'import — on ne sauvegarde
 * la configuration que si ce test réussit. Le message de détail (motif
 * d'erreur IMAP) est destiné à l'AFFICHAGE sur la page : l'auteur de la
 * saisie connaît déjà ce qu'il vient de taper ; le journal, lui, ne
 * reçoit que le nom du service et le résultat, jamais de valeur.
 *
 * @param string $hote        Hôte du serveur IMAP (paramètre SERVEUR_IMAP)
 * @param string $port        Port du serveur IMAP (paramètre PORT_IMAP)
 * @param string $compte     Adresse de la boîte de réception
 * @param string $motDePasse Mot de passe du compte
 * @return array Tableau associatif : 'ok' (bool) et 'message' (détail pour la page)
 */
function testerConnexionImapConfiguration(string $hote, string $port, string $compte, string $motDePasse): array
{
    if ($hote === '' || $compte === '' || $motDePasse === '') {
        return array('ok' => false, 'message' => 'Test IMAP impossible : serveur, compte ou mot de passe absent.');
    }

    // Purge des erreurs IMAP d'un appel précédent (l'extension les accumule)
    @imap_errors();

    // Référence de connexion construite par la fonction partagée : l'utilisateur
    // ne saisit jamais les accolades ; la
    // connexion elle-même est ouverte par la fonction partagée de
    // ImapUtils.php avec les valeurs saisies passées en paramètre
    $serveur = referenceConnexionImap($hote, $port);
    $flux = ouvrirConnexionImap($serveur . 'INBOX', $compte, $motDePasse);

    if ($flux === false) {
        return array('ok' => false, 'message' => 'Connexion IMAP impossible : ' . messageErreurImap());
    }

    fermerConnexionImap($flux);

    return array('ok' => true, 'message' => 'Connexion IMAP réussie.');
}

/**
 * Test RÉEL de connexion MySQL : la connexion dédiée est
 * tentée avec les valeurs saisies, puis refermée — on ne sauvegarde que
 * si elle réussit. Même règle que IMAP : le détail (motif mysqli) part
 * sur la page, jamais dans le journal avec les valeurs.
 *
 * @param string $hote       Hôte MySQL (paramètre HOST)
 * @param string $utilisateur Utilisateur MySQL (secret MYSQL_UTILISATEUR)
 * @param string $motDePasse  Mot de passe MySQL (secret MYSQL_MOTDEPASSE)
 * @param string $base        Base de données (paramètre DB)
 * @return array Tableau associatif : 'ok' (bool) et 'message' (détail pour la page)
 */
function testerConnexionMysqlConfiguration(string $hote, string $utilisateur, string $motDePasse, string $base): array
{
    if ($hote === '' || $utilisateur === '' || $motDePasse === '') {
        return array('ok' => false, 'message' => 'Test MySQL impossible : hôte, utilisateur ou mot de passe absent.');
    }

    // Connexion ouverte (puis refermée) par les fonctions partagées de
    // DatabaseUtils.php : valeurs saisies passées en paramètre,
    // aucune connexion MySQL n'est réécrite ici
    $connexion = ouvrirConnexionMySQL($hote, $utilisateur, $motDePasse, $base);

    if ($connexion === false) {
        return array('ok' => false, 'message' => 'Connexion MySQL impossible : ' . (mysqli_connect_error() ?: 'erreur inconnue'));
    }

    fermerConnexionMySQL($connexion);

    return array('ok' => true, 'message' => 'Connexion MySQL réussie.');
}

/**
 * Test RÉEL d'authentification au webserver OZW672 : la
 * requête d'authentification est réutilisée depuis OzwApiUtils.php
 * (requêteGetOzw672() avec l'adresse IP de la saisie, puis
 * reussiteReponseOzw672()) — aucun client HTTP n'est dupliqué ici. Un
 * échec de requête est déjà journalisé en ERREUR par OzwApiUtils.php
 * (sans aucune valeur de saisie) ; le mot de passe ne transite que dans
 * les paramètres de la requête.
 *
 * @param string $adresseIp   Adresse IP du webserver (paramètre OZW672_IP)
 * @param string $utilisateur  Utilisateur du compte dédié (secret OZW672_UTILISATEUR)
 * @param string $motDePasse   Mot de passe du compte dédié (secret OZW672_MOTDEPASSE)
 * @return array Tableau associatif : 'ok' (bool) et 'message' (détail pour la page)
 */
function testerConnexionOzw672Configuration(string $adresseIp, string $utilisateur, string $motDePasse): array
{
    if ($adresseIp === '' || $utilisateur === '' || $motDePasse === '') {
        return array('ok' => false, 'message' => 'Test OZW672 impossible : adresse, utilisateur ou mot de passe absent.');
    }

    $reponse = requeteGetOzw672('auth/login.json', array('user' => $utilisateur, 'pwd' => $motDePasse), $adresseIp);

    if (!reussiteReponseOzw672($reponse)) {
        return array('ok' => false, 'message' => 'Authentification OZW672 impossible (service /api/auth/login.json) : vérifier l\'adresse IP et les identifiants du compte dédié.');
    }

    return array('ok' => true, 'message' => 'Authentification OZW672 réussie.');
}

?>
