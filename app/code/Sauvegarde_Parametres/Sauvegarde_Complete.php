<?php

/**
 * =====================================================================
 *  Sauvegarde_Complete.php - Inventaire complet des datapoints
 *
 *  Contrôleur de la sauvegarde : toutes les fonctions partagées sont
 *  regroupées dans le moteur commun (Moteur_Inventaire.php). Ce script :
 *  - sélectionne la ou les cibles selon le choix fait dans la page d'index
 *    (PAC, Serveur OZW672, ou les deux) ;
 *  - répond par un FLUX D'ÉVÉNEMENTS JSON (une ligne par mise à jour)
 *    consommé par la page d'index, qui reste affichée : l'animation de la page
 *    d'index, le bouton « Arrêter » et la barre de progression sont insérés
 *    directement dans sa div « Animation_chargement » — aucun changement de
 *    page du début à la fin ;
 *  - lance la collecte et l'export : un CSV + un snapshot JSON par cible.
 *
 *  La PAC est enrichie par correspondance BSB-LAN et notice Atlantic
 *  (appariement par adresse et par numéro de ligne). Le serveur est
 *  exporté sans aucun appariement : toutes les infos disponibles dans son
 *  arbre de menus sont exportées telles quelles.
 *
 *  Lecture seule, uniquement la variante indirecte via l'arbre de menus
 *  (jamais de services _direct, jamais write_datapoint). Séquentiel strict :
 *  une seule requête à la fois, réponse attendue avant la suivante.
 * =====================================================================
 */

include_once __DIR__ . '/../Variables/Variables_Sauvegarde.php';
include_once __DIR__ . '/../Utils/FluxProgressionUtils.php';
include_once __DIR__ . '/../Utils/JournalUtils.php';
include_once __DIR__ . '/Moteur_Inventaire.php';

// Durée d'exécution : 2 requêtes par datapoint (environ 1200 requêtes pour la PAC seule) : run long
set_time_limit(7200);

// ============================ SÉLECTION DES CIBLES ============================

// Choix fait dans la page d'index : 'PAC' (défaut), 'Serveur' ou 'Les_2'
// (lecture partagée valeurPost())
include_once __DIR__ . '/../Utils/RequeteUtils.php';
$typeSauvegarde = valeurPost('type_sauvegarde', 'PAC');

$ciblesConfig = array(
    'PAC' => array(
        'libelle'             => 'PAC',
        'texteEtape'          => 'Sauvegarde des paramètres de la PAC',
        'filtreType'          => $ozw672_type_appareil,
        'nomArbre'            => $ozw672_nom_arbre,
        'prefixeCsv'          => $prefixe_fichier_inventaire_complet,
        'cheminSnapshot'      => $cache_inventaire_complet_json,
        'avecCorrespondances' => true,
    ),
    'Serveur' => array(
        'libelle'             => 'Serveur OZW672',
        'texteEtape'          => 'Sauvegarde des paramètres du serveur',
        'filtreType'          => $ozw672_type_serveur,
        'nomArbre'            => $ozw672_nom_arbre_serveur,
        'prefixeCsv'          => $prefixe_fichier_inventaire_serveur,
        'cheminSnapshot'      => $cache_inventaire_serveur_json,
        'avecCorrespondances' => false,
    ),
);

// "Les_2" n'est pas une clé de $ciblesConfig (c'est la combinaison des deux cibles) :
// la validation porte donc sur la liste des valeurs acceptées, PAS sur les clés du tableau
if (!in_array($typeSauvegarde, array('PAC', 'Serveur', 'Les_2'), true)) {
    afficherBilanFlux('Inventaire complet : impossible', array(), array(
        'Type de sauvegarde inconnu : "' . $typeSauvegarde . '" (valeurs attendues : PAC, Serveur, Les_2).',
    ));
}

$cibles = ($typeSauvegarde === 'Les_2')
    ? array($ciblesConfig['PAC'], $ciblesConfig['Serveur'])
    : array($ciblesConfig[$typeSauvegarde]);

$titreCibles = implode(' et ', array_map(function (array $cible): string {
    return $cible['libelle'];
}, $cibles));

// ============================ VÉRIFICATIONS PRÉALABLES ============================

// Le stockage des données doit être renseigné (paramètre REPERTOIRE_DONNEES —
// le journal y est rangé) : tant qu'il ne l'est pas, AUCUNE opération n'est
// autorisée (la page d'index a normalement déjà désactivé les formulaires,
// cf. Index_script.php) — le POST direct aboutit au même blocage
if (!journalConfigure()) {
    afficherBilanFlux('Inventaire complet : impossible', array(), array(messageJournalNonConfigure()));
}

// Trace du démarrage de la sauvegarde dans le journal
journaliser('=== Inventaire complet démarré : ' . $titreCibles . ' ===');

// Les identifiants du compte OZW672 doivent être renseignés dans la configuration
// (secrets OZW672_UTILISATEUR et OZW672_MOTDEPASSE, chargeur de configuration)
verifierConfigurationOzw672();

// Répertoire de sortie et fichier verrou (une seule opération simultanée sur le webserver)
preparerEnvironnementSauvegarde();

// Garde-fou : disponibilité du webserver
// Garde-fou de disponibilité : le webserver doit répondre au service version.json
if (requeteGetOzw672('version.json') === null) {
    afficherBilanFlux('Inventaire complet : impossible', array(), array(
        'Le webserver OZW672 ne répond pas (service /api/version.json) : ' . valeurConfiguration('parametre', 'OZW672_IP'),
        'Vérifier que le webserver est alimenté et joignable sur le réseau local.',
    ));
}

// Trace DEBUG : webserver joignable
journaliser('Webserver OZW672 disponible : ' . valeurConfiguration('parametre', 'OZW672_IP'), 'DEBUG');

// ============================ PRÉPARATION DES INVENTAIRES ============================

$debut = microtime(true);

$sessionId = ouvrirSessionOzw672();
if ($sessionId === null) {
    afficherBilanFlux('Inventaire complet : impossible', array(), array(
        'Échec de l\'authentification au webserver OZW672 (service /api/auth/login.json).',
        'Vérifier les secrets OZW672_UTILISATEUR et OZW672_MOTDEPASSE dans la configuration.',
    ));
}

// Trace DEBUG : authentification réussie au webserver
journaliser('Session OZW672 ouverte', 'DEBUG');

$appareils = listerAppareilsOzw672($sessionId);
if ($appareils === null) {
    afficherBilanFlux('Inventaire complet : impossible', array(), array(
        'Impossible de récupérer la liste des appareils (service /api/devicelist/list.json).',
    ));
}

// Trace DEBUG : appareils présents sur le bus LPB/BSB
journaliser('Appareils détectés sur le bus : ' . count($appareils), 'DEBUG');

// ============================ DÉMARRAGE DU FLUX D'ÉVÉNEMENTS ============================

// Le flux démarre AVANT le parcours des arbres de menus : l'animation de la
// page d'index reste affichée telle quelle et le bouton « Arrêter » reste actif en
// permanence, y compris pendant la préparation. La barre de progression est annoncée
// ensuite, une fois le nombre total de datapoints connu.
$textePhaseInitiale = ($typeSauvegarde === 'Serveur')
    ? 'Sauvegarde des paramètres du serveur en cours'
    : (($typeSauvegarde === 'Les_2')
        ? 'Sauvegarde des paramètres de la PAC et du serveur en cours'
        : 'Sauvegarde des paramètres de la PAC en cours');
demarrerFluxProgression('Inventaire complet des datapoints : ' . $titreCibles, $textePhaseInitiale);

// Les arbres de menus sont parcourus une fois la page ouverte : le dénominateur de
// la barre est le nombre total de datapoints à sauvegarder, toutes cibles confondues.
$preparations = array();
$totalDatapoints = 0;

// Numérotation GLOBALE des étapes : chaque
// cible apporte 2 étapes — préparation (parcours de l'arbre de menus) puis
// sauvegarde — la numérotation court de bout en bout :
// - « Les 2 » : étapes 1/4 à 4/4 (arbre PAC, arbre serveur, sauvegarde PAC,
//   sauvegarde serveur) ;
// - une cible seule : étapes 1/2 à 2/2.
// Même présentation que les étapes de l'import
$nbEtapes = 2 * count($cibles);
$indexEtape = 0;
foreach ($cibles as $cible) {
    $indexEtape += 1;
    majPhaseFlux('Étape ' . $indexEtape . '/' . $nbEtapes . ' : préparation — parcours de l\'arbre de menus de ' . $cible['libelle'] . '...');
    $preparation = preparerInventaireAppareil(
        $sessionId,
        $appareils,
        $cible['filtreType'],
        $cible['nomArbre'],
        $cible['libelle'],
        'arretDemande'
    );

    // Arrêt demandé pendant la préparation (bouton « Arrêter ») : aucun datapoint
    // n'a encore été collecté, aucun CSV n'a été écrit
    if (!empty($preparation['interrompu'])) {
        terminerFluxProgression('fin', 'Inventaire interrompu', array(
            'Interruption demandée depuis la page de progression (bouton « Arrêter ») pendant le parcours des arbres de menus.',
            'Aucun datapoint n\'a encore été collecté : aucun CSV n\'a été écrit.',
            'Durée : ' . number_format(microtime(true) - $debut, 1) . ' s',
        ));
    }

    $preparations[] = array(
        'config' => $cible,
        'prep'   => $preparation,
    );
    $totalDatapoints += count($preparation['inventaire']);

    // Trace DEBUG : arbre de la cible parcouru, nombre de datapoints prêts
    journaliser('Arbre de ' . $cible['libelle'] . ' parcouru : ' . count($preparation['inventaire'])
        . ' datapoint(s) collecté(s) dans l\'inventaire', 'DEBUG');
}

// ============================ INJECTION DE LA BARRE DE PROGRESSION ============================

annoncerBarreProgression($totalDatapoints, 'datapoint(s)');

// Trace DEBUG : total de datapoints de l'exécution, dénominateur de la barre
journaliser('Total datapoints de l\'inventaire : ' . $totalDatapoints, 'DEBUG');

// ============================ COLLECTE ET EXPORT ============================

// Horodatage commun aux fichiers d'un même run (les 2 CSV d'une exécution
// « Les 2 » portent le même horodatage)
$horodatage = date('Ymd_His');

$resultats = array();
$offsetProgression = 0;
$interrompu = false;

// La numérotation CONTINUE ici : les étapes de
// sauvegarde suivent les étapes de préparation — « Les 2 » affiche ainsi
// 3/4 puis 4/4, une cible seule 2/2
foreach ($preparations as $preparation) {
    $indexEtape += 1;

    // Phase affichée pendant toute la collecte de cette cible : l'étape en
    // cours et ce qu'elle sauvegarde
    majPhaseFlux('Étape ' . $indexEtape . '/' . $nbEtapes . ' : ' . $preparation['config']['texteEtape'] . '...');

    $resultats[] = collecterEtExporterInventaire($sessionId, $preparation['prep'], array(
        'libelle'             => $preparation['config']['libelle'],
        'avecCorrespondances' => $preparation['config']['avecCorrespondances'],
        'prefixeCsv'          => $preparation['config']['prefixeCsv'],
        'cheminSnapshot'      => $preparation['config']['cheminSnapshot'],
        'horodatage'          => $horodatage,
        'offsetProgression'   => $offsetProgression,
        'totalProgression'    => $totalDatapoints,
    ));
    $offsetProgression += count($preparation['prep']['inventaire']);

    // Arrêt demandé depuis la page de progression : la cible en cours est exportée
    // (CSV partiel), les cibles restantes ne sont PAS traitées
    if (!empty($resultats[count($resultats) - 1]['interrompu'])) {
        $interrompu = true;
        break;
    }
}

// ============================ BILAN ============================

$duree = microtime(true) - $debut;

$lignesBilan = array();
$totalEchecs = 0;
foreach ($resultats as $resultat) {
    $lignesBilan = array_merge($lignesBilan, $resultat['bilan']);
    $totalEchecs += $resultat['statistiques']['descEchecs'] + $resultat['statistiques']['readEchecs'];
}
if ($interrompu) {
    $lignesBilan[] = 'Interruption demandée depuis la page de progression (bouton « Arrêter ») : arrêt à la fin du datapoint en cours.';
    $lignesBilan[] = 'Les CSV et snapshots des cibles déjà collectées (ou de la cible en cours, avec ses lignes déjà lues) ont bien été écrits ; les cibles restantes ne sont pas traitées.';
}
$lignesBilan[] = 'Durée : ' . number_format($duree, 1) . ' s';

$erreursBilan = array();
if ($totalEchecs > 0) {
    $erreursBilan[] = $totalEchecs . ' requête(s) de lecture ont échoué (valeurs correspondantes absentes du CSV).';
}

// Termine le flux par l'événement « fin » : le bilan est journalisé
// automatiquement par terminerFluxProgression()
terminerFluxProgression('fin',
    $interrompu ? 'Inventaire interrompu' : 'Inventaire complet terminé',
    $lignesBilan,
    $erreursBilan
);

?>
