<?php
// L'assistant ne doit JAMAIS être servi depuis le cache du navigateur :
// l'état de la configuration (présente ou non) peut avoir changé entre-temps
include_once __DIR__ . '/../Utils/CacheUtils.php';
envoyerEntetesNoCache();

// Assistant de première installation : tant que la configuration
// générée n'existe pas, la page d'index redirige ICI. Une fois les deux
// fichiers JSON écrits, l'assistant est VERROUILLÉ (la configuration se
// règle ensuite depuis la page de réglages, jamais ici).
include_once __DIR__ . '/../Utils/ConfigurationUtils.php';

// Anti-cache des feuilles de style : suffixe ?v= basé sur le filemtime
include_once __DIR__ . '/../Utils/CacheUtils.php';
$Version_styles = versionCacheFichiers(array(
    __DIR__ . '/../../styles/Global_style.css',
    __DIR__ . '/../../styles/Reglages_style.css',
));

// Utilitaires partagés des pages de configuration (description des champs,
// validation, tests de connexion, rendu, valeurs à afficher) et journalisation
// des actions
include_once __DIR__ . '/Reglages_Commun.php';
include_once __DIR__ . '/../Utils/NavigationUtils.php';

// Assistant VERROUILLÉ : la configuration générée existe, aucune saisie
// n'est plus acceptée ici — la configuration se règle dans la page de
// réglages (le critère de verrouillage est configurationGenereeExiste(),
// fonction partagée du chargeur de configuration)
$assistant_verrouille = configurationGenereeExiste();

$erreurs = array();
$futures_valeurs = array();

if (!$assistant_verrouille && $_SERVER['REQUEST_METHOD'] === 'POST') {

    // Lecture et validation des réglages fonctionnels (validation serveur
    // systématique : types, enums, répertoires contrôlés — jamais seulement
    // côté navigateur)
    $validation = validerSaisiesReglages(lireSaisiesReglages());
    $erreurs = $validation['erreurs'];
    $futures_valeurs = $validation['valeurs'];

    // Lecture des identifiants : en première installation, chaque service
    // doit être complètement renseigné (identifiant ET mot de passe) — les
    // champs sont en écriture seule, aucune valeur n'est jamais renvoyée
    // au navigateur, et rien n'est journalisé avec une valeur
    // Lecture partagée : la boucle sur decrireIdentifiants() vit
    // dans lireSaisiesSecrets() (Reglages_Commun.php), commune avec la page
    // de réglages
    $futurs_secrets = lireSaisiesSecrets();
    foreach (decrireIdentifiants() as $service => $description) {
        if ($futurs_secrets[$description['identifiant']] === '' || $futurs_secrets[$description['motdepasse']] === '') {
            $erreurs[] = 'Les identifiants ' . $description['libelle'] . ' sont requis';
        }
    }

    // Tests de connexion RÉELS avant toute sauvegarde (on ne sauvegarde
    // que si tout fonctionne) : IMAP, MySQL dédiée, authentification OZW672.
    // Un échec n'écrit RIEN : l'utilisateur corrigera sans avoir verrouillé
    // la configuration avec une faute de frappe
    if (empty($erreurs)) {
        $testImap = testerConnexionImapConfiguration($futures_valeurs['SERVEUR_IMAP'], $futures_valeurs['PORT_IMAP'], $futurs_secrets['COMPTE_MAIL'], $futurs_secrets['MOT_DE_PASSE_MAIL']);
        $testMysql = testerConnexionMysqlConfiguration($futures_valeurs['HOST'], $futurs_secrets['MYSQL_UTILISATEUR'], $futurs_secrets['MYSQL_MOTDEPASSE'], $futures_valeurs['DB']);
        $testOzw672 = testerConnexionOzw672Configuration($futures_valeurs['OZW672_IP'], $futurs_secrets['OZW672_UTILISATEUR'], $futurs_secrets['OZW672_MOTDEPASSE']);

        if (!$testImap['ok']) {
            $erreurs[] = $testImap['message'];
        }
        if (!$testMysql['ok']) {
            $erreurs[] = $testMysql['message'];
        }
        if (!$testOzw672['ok']) {
            $erreurs[] = $testOzw672['message'];
        }

        if (!empty($erreurs)) {
            journaliser("Assistant de première installation : échec d'un test de connexion (IMAP / MySQL / OZW672), configuration non enregistrée", 'ERREUR');
        }
    }

    // Tout fonctionne : écriture des DEUX fichiers JSON (écriture atomique —
    // fichier temporaire + renommage, chmod 600) puis
    // assistant verrouillé par l'existence même de ces fichiers
    if (empty($erreurs)) {
        $parametresEcrits = enregistrerParametres($futures_valeurs);
        $secretsEcrits = enregistrerConfiguration('secret', $futurs_secrets);

        if ($parametresEcrits && $secretsEcrits) {
            journaliser('Configuration initiale enregistrée par l\'assistant de première installation (tests de connexion validés avant écriture)');
            header('Location: /public/index.php');
            exit;
        }

        journaliser('Assistant de première installation : écriture de la configuration impossible', 'ERREUR');
        $erreurs[] = 'Écriture de la configuration impossible : vérifier les droits en écriture sur le dossier private/ de l\'application et sur le répertoire de stockage des données.';
    }
} elseif (!$assistant_verrouille) {
    journaliser('Ouverture de l\'assistant de première installation');
}

$valeurs_affichees = valeursAfficheesReglages($futures_valeurs);

?>

<!DOCTYPE html>

<html>

    <head>

        <title>Installation de l'application</title>

        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />
        <link rel="stylesheet" href="/app/styles/Reglages_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php echo baliseScriptTheme() ?>

    </head>

    <body>

        <!-- En-tête commun ALLÉGÉ : marque seule, pas d'onglets —
             sans configuration, les graphes, la sauvegarde et les réglages ne
             sont pas utilisables, aucun onglet ne doit y mener -->
        <?php echo enteteCommun(null) ?>

        <div class="Contenu_Page">

        <h1>Installation de l'application</h1>

<?php   if ($assistant_verrouille): ?>

        <!-- Assistant VERROUILLÉ : la configuration générée existe, la
             configuration se règle dans la page de réglages, jamais ici -->
        <p class="Blocage_Journal">L'installation a déjà été réalisée : l'assistant est verrouillé. Les réglages s'ajustent depuis la page des réglages de l'application.</p>

        <p> <a class="Bouton" href="/public/index.php">Retour au menu</a> </p>
        <p> <a href="/app/code/Parametres/Page_Reglages.php">Ouvrir la page des réglages de l'application</a> </p>

<?php   else: ?>

        <p>Bienvenue ! Avant d'utiliser l'application, renseignez son paramétrage ci-dessous. Les connexions (boîte de réception, base de données, webserver) sont <strong>testées réellement</strong> avant l'enregistrement : rien n'est sauvegardé tant qu'elles ne fonctionnent pas. Les champs marqués <span class="Requis">*</span> sont requis.</p>

<?php       if (!empty($erreurs)): ?>

        <!-- Erreurs de validation ou de test : affichées nominalement, la
             configuration n'a PAS été enregistrée -->
        <p class="Blocage_Journal">La configuration n'a pas été enregistrée :</p>
        <ul class="Liste_Erreurs">
<?php           foreach ($erreurs as $erreur): ?>
            <li><?php echo htmlspecialchars($erreur) ?></li>
<?php           endforeach; ?>
        </ul>

<?php       endif; ?>

        <form action="/app/code/Parametres/Assistant_Installation.php" method="post">

<?php       foreach (decrireReglages() as $cle => $section): ?>
<?php           echo renduSectionReglages($section, $valeurs_affichees, $cle, true) ?>
<?php       endforeach; ?>

            <p class="Actions_Formulaire">
                <button type="submit" class="Bouton_Principal">Tester les connexions et installer</button>
            </p>

        </form>

<?php   endif; ?>

        </div>

    </body>

</html>
