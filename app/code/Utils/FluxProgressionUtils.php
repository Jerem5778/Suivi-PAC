<?php

/**
 * =====================================================================
 *  FluxProgressionUtils.php - Flux d'événements JSON vers la page d'index
 *
 *  Fonctions partagées par toutes les opérations longues lancées depuis la
 *  page d'index (sauvegarde des paramètres, importation des mails/fichiers
 *  en BDD) : le contrôleur répond par un FLUX D'ÉVÉNEMENTS JSON
 *  (une ligne par mise à jour), consommé au fil de l'eau par la page
 *  d'index (XMLHttpRequest + onprogress) qui reste affichée — aucun
 *  changement de page du début à la fin.
 *
 *  Types d'événements émis (une ligne JSON par événement) :
 *  - 'demarrage'   : {type, titre, texte}          — début de l'opération
 *  - 'phase'       : {type, texte}                 — nouveau texte de phase
 *  - 'barre'       : {type, total, unite}          — annonce la barre (0 %)
 *  - 'progression' : {type, fait, total}           — fait / total traités
 *  - 'fin'         : {type, titre, lignes, erreurs}   — bilan final
 *  - 'erreur'      : idem                          — erreur bloquante
 *
 *  Fonctions disponibles :
 *  - emettreEvenementFlux()      : Émet un événement (ligne JSON + flush)
 *  - demarrerFluxProgression()   : Démarre le flux (désactive la bufferisation)
 *  - majPhaseFlux()              : Met à jour le texte de phase
 *  - annoncerBarreProgression()  : Annonce le total de la barre de progression
 *  - majProgressionFlux()        : Incrémente la barre de progression
 *  - terminerFluxProgression()   : Termine le flux ('fin' ou 'erreur') et arrête le script
 *  - afficherBilanFlux()         : Termine le flux par le bilan ('fin')
 *
 *  Journalisation : chaque bilan final ('fin' ou 'erreur') est
 *  systématiquement écrit dans le journal du jour via
 *  app/code/Utils/JournalUtils.php, avec horodatage et niveau (ERREUR pour
 *  les messages d'erreur).
 * =====================================================================
 */

include_once __DIR__ . '/JournalUtils.php';

// Flag global : true dès que le flux d'événements vers la page d'index a démarré
$flux_progression_demarre = false;

/**
 * Émet un événement vers la page d'index : une ligne JSON unique, poussée
 * immédiatement (flush). La page d'index consomme ce flux au fur et à
 * mesure (XMLHttpRequest + onprogress) et met à jour la div
 * « Animation_chargement » : texte de phase, bouton « Arrêter », barre de
 * progression, bilan final.
 *
 * La compression et la bufferisation de sortie sont désactivées au démarrage
 * du flux (demarrerFluxProgression) pour que les événements partent
 * réellement au fil de l'eau.
 *
 * @param array $evenement L'événement à émettre (tableau associatif : type + données)
 * @return void
 */
function emettreEvenementFlux(array $evenement): void
{
    echo json_encode($evenement, JSON_UNESCAPED_UNICODE) . "\n";
    flush();
}

/**
 * Démarre le flux d'événements vers la page d'index : le premier événement
 * (« demarrage ») est émis immédiatement — l'animation de la page d'index
 * (déjà affichée) reste en place. La barre de progression est annoncée
 * ensuite (« barre »), une fois le nombre total d'éléments connu.
 *
 * @param string $titre Le titre de l'opération (affiché dans le bilan final)
 * @param string $textePhase Le texte de phase initial (affiché par la page d'index)
 * @return void
 */
function demarrerFluxProgression(string $titre, string $textePhase): void
{
    global $flux_progression_demarre;

    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    $flux_progression_demarre = true;

    // Remplissage initial : force l'envoi du premier paquet vers le navigateur
    echo '// ' . str_repeat(' ', 4096) . "\n";
    flush();

    emettreEvenementFlux(array(
        'type'  => 'demarrage',
        'titre' => $titre,
        'texte' => $textePhase,
    ));
}

/**
 * Met à jour le texte de phase affiché par l'animation de la page d'index.
 *
 * @param string $texte Le texte de phase à afficher
 * @return void
 */
function majPhaseFlux(string $texte): void
{
    emettreEvenementFlux(array('type' => 'phase', 'texte' => $texte));
}

/**
 * Annonce le nombre total d'éléments à traiter : la page d'index affiche
 * alors la barre de progression (0 %) dans la div d'animation. Un nouvel
 * appel réinitialise la barre (utile quand une opération comporte plusieurs
 * phases avec chacune son propre total).
 *
 * @param int $total Le nombre total d'éléments à traiter (dénominateur de la barre)
 * @param string $unite Le libellé de l'unité affichée dans le texte de progression
 *                      (ex : 'datapoint(s)', 'mail(s)', 'fichier(s)')
 * @return void
 */
function annoncerBarreProgression(int $total, string $unite = 'élément(s)'): void
{
    emettreEvenementFlux(array('type' => 'barre', 'total' => $total, 'unite' => $unite));
}

/**
 * Met à jour la barre de progression (éléments traités / éléments à traiter).
 *
 * @param int $fait Le nombre d'éléments déjà traités
 * @param int $total Le nombre total d'éléments à traiter
 * @return void
 */
function majProgressionFlux(int $fait, int $total): void
{
    emettreEvenementFlux(array('type' => 'progression', 'fait' => $fait, 'total' => $total));
}

/**
 * Termine le flux par l'événement final (bilan ou erreur) et arrête le script.
 *
 * @param string $type Le type d'événement final ('fin' : bilan, 'erreur' : erreur bloquante)
 * @param string $titre Le titre du bilan
 * @param array $lignes Les lignes d'information à afficher (tableau de chaînes)
 * @param array $erreurs Les messages d'erreur à afficher (tableau de chaînes)
 * @return void
 */
function terminerFluxProgression(string $type, string $titre, array $lignes, array $erreurs = array()): void
{
    // Journalisation systématique du bilan final dans le journal du jour :
    // tous les messages de fin d'opération (bilan, erreurs)
    // y sont tracés, sans avoir à tous les afficher à l'écran
    journaliser('=== ' . $titre . ' ===');
    foreach ($lignes as $ligne) {
        journaliser((string) $ligne);
    }
    foreach ($erreurs as $erreur) {
        journaliser((string) $erreur, 'ERREUR');
    }

    emettreEvenementFlux(array(
        'type'    => $type,
        'titre'   => $titre,
        'lignes'  => array_values($lignes),
        'erreurs' => array_values($erreurs),
    ));
    flush();
    exit();
}

/**
 * Termine le script en émettant l'événement « fin » : la page d'index affiche
 * alors le bilan (titre, erreurs, lignes d'information) dans sa div de résultat.
 *
 * @param string $titre Le titre du bilan
 * @param array $lignes Les lignes d'information à afficher (tableau de chaînes)
 * @param array $erreurs Les messages d'erreur à afficher (tableau de chaînes)
 * @return void
 */
function afficherBilanFlux(string $titre, array $lignes, array $erreurs = array()): void
{
    terminerFluxProgression('fin', $titre, $lignes, $erreurs);
}

?>
