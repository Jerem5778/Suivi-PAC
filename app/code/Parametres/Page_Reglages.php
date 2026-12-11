<?php
// La page de réglages ne doit JAMAIS être servie depuis le cache du
// navigateur : les valeurs affichées changent à chaque enregistrement
// — mêmes en-têtes que index.php
include_once __DIR__ . '/../Utils/CacheUtils.php';
envoyerEntetesNoCache();

/**
 * =====================================================================
 *  Page_Reglages.php - Page de réglages des paramètres de l'application
 *
 *  Chaque paramètre déclaré dans le chargeur de
 *  configuration (catalogueParametres(), ConfigurationUtils.php) peut y
 *  être ajusté, groupé par section (IMAP, tri des mails, stockage des
 *  données, MySQL, OZW672, journal) : les IDENTIFIANTS et
 *  mots de passe de chaque connexion sont regroupés DANS leur section
 *  thématique (IMAP avec IMAP, MySQL avec MySQL, OZW672 avec OZW672),
 *  sans section séparée.
 *
 *  Règles non négociables :
 *  - VALIDATION SERVEUR systématique (types, enums, répertoires contrôlés
 *    côté serveur), jamais seulement côté navigateur ;
 *  - champs d'identifiants en ÉCRITURE SEULE : mot de passe vide =
 *    inchangé, les valeurs ne sont JAMAIS renvoyées au navigateur (pas de
 *    pré-remplissage), la page affiche uniquement « configuré » ;
 *  - JAMAIS journalisés avec leur valeur : le journal ne mentionne au plus
 *    le NOM du paramètre ou du service concerné ;
 *  - TEST AVANT ÉCRITURE : seuls les services dont la connexion est
 *    concernée par une modification sont re-testés, contre le service réel ;
 *    si le test échoue, RIEN n'est écrit et l'ancien mot de passe continue
 *    de fonctionner — impossible de se verrouiller dehors ;
 *  - ÉCRITURE ATOMIQUE des DEUX fichiers (fichier temporaire + renommage) ;
 *  - la page reste pleinement accessible MÊME QUAND LA CONNEXION MYSQL EST
 *    CASSÉE : elle ne dépend que du chargeur de configuration et des
 *    fichiers, jamais d'une requête en base.
 *
 *  Toute action et toute erreur sont historisées dans le journal
 *  (JournalUtils.php).
 * =====================================================================
 */

// Anti-cache des feuilles de style : suffixe ?v= basé sur le filemtime
include_once __DIR__ . '/../Utils/CacheUtils.php';
$Version_styles = versionCacheFichiers(array(
    __DIR__ . '/../../styles/Global_style.css',
    __DIR__ . '/../../styles/Reglages_style.css',
));

// Utilitaires partagés des pages de configuration (description des champs,
// validation, tests de connexion, rendu — Reglages_Commun.php, qui inclut le
// chargeur de configuration ConfigurationUtils.php) et journalisation
// Utilitaires des pages de configuration : description des champs, validation,
// tests de connexion, rendu ET valeurs à afficher (valeursAfficheesReglages(),
// fonction partagée avec l'assistant) — la page et l'assistant utilisent les
// mêmes briques, aucune n'est dupliquée
include_once __DIR__ . '/Reglages_Commun.php';
include_once __DIR__ . '/../Utils/NavigationUtils.php';

$erreurs = array();
$messages = array();
$futures_valeurs = array();

// ============================ TRAITEMENT DES ACTIONS ============================

$action = valeurPost('action', '');

if ($action === 'enregistrer' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validation serveur des réglages fonctionnels (types, enums, chemins)
    $validation = validerSaisiesReglages(lireSaisiesReglages());
    $erreurs = $validation['erreurs'];
    $futures_valeurs = $validation['valeurs'];

    // Identification des paramètres réellement modifiés (pour l'audit et
    // pour ne re-tester que les connexions concernées) — comparaison avec
    // la configuration actuelle du chargeur
    $parametresModifies = array();
    foreach ($futures_valeurs as $nom => $valeur) {
        if ($valeur !== valeurConfiguration('parametre', $nom)) {
            $parametresModifies[] = $nom;
        }
    }

    // Lecture des identifiants saisis : ÉCRITURE SEULE — chaque champ vide
    // (identifiant ou mot de passe) signifie « inchangé » ; seules les
    // valeurs saisies participent à l'écriture, aucune n'est affichée.
    // Lecture partagée : lireSaisiesSecrets() (Reglages_Commun.php)
    $secretsSaisis = lireSaisiesSecrets();

    if (empty($erreurs)) {

        // Valeurs effectives par service : saisie si fournie, sinon la
        // valeur actuelle (mot de passe vide = inchangé) — ce sont elles
        // qui sont testées contre le service réel
        $compteMail = ($secretsSaisis['COMPTE_MAIL'] !== '') ? $secretsSaisis['COMPTE_MAIL'] : valeurConfiguration('secret', 'COMPTE_MAIL');
        $motDePasseMail = ($secretsSaisis['MOT_DE_PASSE_MAIL'] !== '') ? $secretsSaisis['MOT_DE_PASSE_MAIL'] : valeurConfiguration('secret', 'MOT_DE_PASSE_MAIL');
        $utilisateurMysql = ($secretsSaisis['MYSQL_UTILISATEUR'] !== '') ? $secretsSaisis['MYSQL_UTILISATEUR'] : valeurConfiguration('secret', 'MYSQL_UTILISATEUR');
        $motDePasseMysql = ($secretsSaisis['MYSQL_MOTDEPASSE'] !== '') ? $secretsSaisis['MYSQL_MOTDEPASSE'] : valeurConfiguration('secret', 'MYSQL_MOTDEPASSE');
        $utilisateurOzw = ($secretsSaisis['OZW672_UTILISATEUR'] !== '') ? $secretsSaisis['OZW672_UTILISATEUR'] : valeurConfiguration('secret', 'OZW672_UTILISATEUR');
        $motDePasseOzw = ($secretsSaisis['OZW672_MOTDEPASSE'] !== '') ? $secretsSaisis['OZW672_MOTDEPASSE'] : valeurConfiguration('secret', 'OZW672_MOTDEPASSE');

        // Services à re-tester : uniquement ceux dont la connexion est
        // touchée par une modification (serveur, identifiant ou mot de
        // passe) — une connexion non modifiée est déjà éprouvée
        $imapConcerne = !empty(array_intersect($parametresModifies, array('SERVEUR_IMAP')))
            || $secretsSaisis['COMPTE_MAIL'] !== '' || $secretsSaisis['MOT_DE_PASSE_MAIL'] !== '';
        $mysqlConcerne = !empty(array_intersect($parametresModifies, array('HOST', 'DB')))
            || $secretsSaisis['MYSQL_UTILISATEUR'] !== '' || $secretsSaisis['MYSQL_MOTDEPASSE'] !== '';
        $ozwConcerne = !empty(array_intersect($parametresModifies, array('OZW672_IP')))
            || $secretsSaisis['OZW672_UTILISATEUR'] !== '' || $secretsSaisis['OZW672_MOTDEPASSE'] !== '';

        // TEST AVANT ÉCRITURE : à la moindre modification
        // concernée, le service est interrogé avec les valeurs effectives
        // ; un échec n'écrit RIEN et le mot de passe en place continue de
        // fonctionner — impossible de se verrouiller dehors avec une faute
        // de frappe. Cas visé (MySQL cassé) : seul le NOUVEAU couple est
        // testé, puis sauvegardé
        if ($imapConcerne) {
            $testImap = testerConnexionImapConfiguration($futures_valeurs['SERVEUR_IMAP'], $futures_valeurs['PORT_IMAP'], $compteMail, $motDePasseMail);
            if (!$testImap['ok']) {
                $erreurs[] = $testImap['message'];
            }
        }
        if ($mysqlConcerne) {
            $testMysql = testerConnexionMysqlConfiguration($futures_valeurs['HOST'], $utilisateurMysql, $motDePasseMysql, $futures_valeurs['DB']);
            if (!$testMysql['ok']) {
                $erreurs[] = $testMysql['message'];
            }
        }
        if ($ozwConcerne) {
            $testOzw = testerConnexionOzw672Configuration($futures_valeurs['OZW672_IP'], $utilisateurOzw, $motDePasseOzw);
            if (!$testOzw['ok']) {
                $erreurs[] = $testOzw['message'];
            }
        }

        if (!empty($erreurs)) {
            journaliser('Page de réglages : échec d\'un test de connexion, configuration non enregistrée', 'ERREUR');
        }
    }

    if (empty($erreurs)) {

        // ÉCRITURE ATOMIQUE des fichiers (temporaire + renommage, chmod 600)
        // : les secrets non
        // resaisis ne sont jamais perdus (fusion côté chargeur)
        $secretsAEcrire = array();
        foreach ($secretsSaisis as $nom => $valeur) {
            if ($valeur !== '') {
                $secretsAEcrire[$nom] = $valeur;
            }
        }

        $parametresEcrits = enregistrerParametres($futures_valeurs);
        $secretsEcrits = empty($secretsAEcrire) ? true : enregistrerConfiguration('secret', $secretsAEcrire);

        if ($parametresEcrits && $secretsEcrits) {

            // Journal d'audit minimal : seulement les NOMS —
            // « Page de réglages : paramètre JOURNAL_NIVEAU modifié »,
            // « Page de réglages : mot de passe IMAP modifié » — jamais
            // aucune valeur, quel que soit le niveau de détails
            foreach ($parametresModifies as $nom) {
                journaliser('Page de réglages : paramètre ' . $nom . ' modifié');
            }
            if ($secretsSaisis['COMPTE_MAIL'] !== '' || $secretsSaisis['MOT_DE_PASSE_MAIL'] !== '') {
                journaliser('Page de réglages : identifiant et/ou mot de passe IMAP modifié (test réussi avant écriture)');
            }
            if ($secretsSaisis['MYSQL_UTILISATEUR'] !== '' || $secretsSaisis['MYSQL_MOTDEPASSE'] !== '') {
                journaliser('Page de réglages : identifiant et/ou mot de passe MySQL modifié (test réussi avant écriture)');
            }
            if ($secretsSaisis['OZW672_UTILISATEUR'] !== '' || $secretsSaisis['OZW672_MOTDEPASSE'] !== '') {
                journaliser('Page de réglages : identifiant et/ou mot de passe OZW672 modifié (test réussi avant écriture)');
            }

            $messages[] = 'Réglages enregistrés.';
            $futures_valeurs = array();

        } else {
            journaliser('Page de réglages : écriture de la configuration impossible', 'ERREUR');
            $erreurs[] = 'Écriture de la configuration impossible : vérifier les droits en écriture sur le dossier private/ de l\'application et sur le répertoire de stockage des données.';
        }
    }

} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    journaliser('Ouverture de la page de réglages de l\'application');
}

$valeurs_affichees = valeursAfficheesReglages($futures_valeurs);

?>

<!DOCTYPE html>

<html>

    <head>

        <title>Réglages de l'application</title>

        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />
        <link rel="stylesheet" href="/app/styles/Reglages_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php echo baliseScriptTheme() ?>

    </head>

    <body>

        <!-- En-tête commun : marque PAC, onglets (onglet Réglages actif),
             thème -->
        <?php echo enteteCommun('Réglages') ?>

        <div class="Contenu_Page">

        <h1>Réglages de l'application</h1>

<?php   if (!empty($erreurs)): ?>

        <!-- Erreurs de validation ou de test : la configuration n'a PAS
             été enregistrée, les réglages en vigueur continuent de s'appliquer -->
        <p class="Blocage_Journal">La configuration n'a pas été enregistrée :</p>
        <ul class="Liste_Erreurs">
<?php       foreach ($erreurs as $erreur): ?>
            <li><?php echo htmlspecialchars($erreur) ?></li>
<?php       endforeach; ?>
        </ul>

<?php   endif; ?>

<?php   if (!empty($messages)): ?>
<?php       foreach ($messages as $message): ?>
        <p class="Info"><?php echo htmlspecialchars($message) ?></p>
<?php       endforeach; ?>
<?php   endif; ?>

        <form action="/app/code/Parametres/Page_Reglages.php" method="post">

<?php       foreach (decrireReglages() as $cle => $section): ?>
<?php           echo renduSectionReglages($section, $valeurs_affichees, $cle, false) ?>
<?php       endforeach; ?>

            <p class="Actions_Formulaire">
                <button type="submit" name="action" value="enregistrer" class="Bouton_Principal">Tester et enregistrer</button>
            </p>

        </form>

        </div>

    </body>

</html>
