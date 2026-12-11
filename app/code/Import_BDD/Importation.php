<?php

/**
 * =====================================================================
 *  Importation.php - Point d'entrée principal pour l'importation des données
 *
 *  Contrôleur de l'importation : comme la sauvegarde des
 *  paramètres, le formulaire de la page d'index est envoyé en AJAX et ce
 *  script répond par un FLUX D'ÉVÉNEMENTS JSON (une ligne par mise à jour,
 *  consommé au fil de l'eau par la page) — aucun changement de page : la
 *  page d'index reste affichée avec la barre de progression commune
 *  (app/code/Utils/FluxProgressionUtils.php) et le bilan final.
 *
 *  Deux étapes, chacune avec sa propre barre de progression (qui recommence à 0)
 *  et son texte de phase préfixé par le numéro d'étape :
 *  1. « Étape 1/2 : Traitement des mails » — si des mails sont en attente, récupération
 *     de leurs pièces jointes CSV dans le répertoire d'import (barre : n mail(s)) ;
 *  2. « Étape 2/2 : Import des fichiers dans la BDD » — import des fichiers CSV présents
 *     dans le répertoire (y compris ceux des mails) dans la base MySQL (barre : m fichier(s)).
 *
 *  Ce script n'est appelé que depuis le formulaire de la page d'index
 *  (POST avec Quantite_mails et Quantite_fichiers).
 * =====================================================================
 */

include_once __DIR__ . '/../Variables/Variables_Donnees.php';
include_once __DIR__ . '/../Utils/FluxProgressionUtils.php';

// ============================ GARDE-FOU : JOURNAL NON CONFIGURÉ ============================

// Le stockage des données doit être renseigné (paramètre REPERTOIRE_DONNEES —
// le journal y est rangé) : tant qu'il ne l'est pas, AUCUNE opération n'est
// autorisée (la page d'index a normalement déjà désactivé les formulaires,
// cf. Index_script.php) — le POST direct aboutit au même blocage
if (!journalConfigure()) {
    demarrerFluxProgression('Importation impossible', '');
    afficherBilanFlux('Importation impossible : journal non configuré', array(), array(messageJournalNonConfigure()));
}

// ============================ RÉCUPÉRATION DES DONNÉES ============================

// Quantités transmises via POST depuis index.php (lecture partagée valeurPost())
include_once __DIR__ . '/../Utils/RequeteUtils.php';
$Quantite_mails = valeurPost('Quantite_mails', 0, 'entier');
$Quantite_fichiers = valeurPost('Quantite_fichiers', 0, 'entier');

// ============================ DÉMARRAGE DU FLUX D'ÉVÉNEMENTS ============================

$debut = microtime(true);

demarrerFluxProgression('Importation des dernières données', 'Préparation de l\'importation...');

$lignesBilan = array();
$erreursBilan = array();

// ============================ 1. RÉCUPÉRATION DES PIÈCES JOINTES DES MAILS ============================

// Uniquement si des mails sont présents en attente de traitement.
// Le script inclus annonce sa propre barre de progression (un mail traité = un
// incrément, unité affichée : mail(s)) et retourne son bilan (lignes + erreurs).
if ($Quantite_mails > 0) {
    majPhaseFlux('Étape 1/2 : Traitement des mails...');
    $resultatMails = require __DIR__ . '/Importation_csv_dans_repertoire.php';
    $lignesBilan = array_merge($lignesBilan, $resultatMails['lignes']);
    $erreursBilan = array_merge($erreursBilan, $resultatMails['erreurs']);
}

// ============================ 2. IMPORTATION DES FICHIERS CSV DANS LA BDD ============================

// Si des fichiers CSV sont déjà présents dans le répertoire OU si des mails
// ont été importés (leurs pièces jointes ont alors été ajoutées au répertoire).
// Le script inclus annonce sa propre barre de progression, qui RECOMMENCE À 0
// (un fichier importé = un incrément, unité affichée : fichier(s), y compris les
// CSV qui viennent d'être récupérés des mails) et retourne son bilan (lignes + erreurs).
if ($Quantite_fichiers > 0 || $Quantite_mails > 0) {
    majPhaseFlux('Étape 2/2 : Import des fichiers dans la BDD...');
    $resultatBdd = require __DIR__ . '/Importation_donnees_dans_bdd.php';
    $lignesBilan = array_merge($lignesBilan, $resultatBdd['lignes']);
    $erreursBilan = array_merge($erreursBilan, $resultatBdd['erreurs']);
}

// ============================ BILAN FINAL ============================

$lignesBilan[] = 'Durée : ' . number_format(microtime(true) - $debut, 1) . ' s';

// Termine le flux par l'événement « fin » : la page d'index affiche le bilan
// (titre, erreurs, lignes) dans sa div de résultat, avec un lien « Retour au menu ».
// Le bilan complet est journalisé automatiquement par terminerFluxProgression()
// — l'écran n'affiche que ce bilan résumé.
terminerFluxProgression('fin', 'Importation terminée', $lignesBilan, $erreursBilan);

?>
