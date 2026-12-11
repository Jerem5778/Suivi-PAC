<?php

/**
 * =====================================================================
 *  Arret_Inventaire.php - Demande d'arrêt d'un inventaire en cours
 *
 *  Appelé par le bouton « Arrêter » de la page de progression (requete
 *  XMLHttpRequest asynchrone : la page de progression reste affichée et
 *  continue de suivre l'avancement jusqu'à l'arrêt effectif).
 *
 *  Principe : ce script ne touche JAMAIS au webserver ni au bus. Il crée
 *  simplement le fichier de demande d'arrêt ($fichier_arret_sauvegarde) ;
 *  le moteur (Moteur_Inventaire.php) le détecte entre deux lectures de
 *  datapoints et arrête proprement : export des lignes déjà collectées,
 *  bilan « Inventaire interrompu », suppression du fichier d'arrêt et du
 *  verrou.
 * =====================================================================
 */

include_once __DIR__ . '/../Variables/Variables_Sauvegarde.php';
include_once __DIR__ . '/../Utils/NavigationUtils.php';
include_once __DIR__ . '/../Utils/CacheUtils.php';

// La demande d'arrêt n'a de sens que si un inventaire est en cours (fichier verrou présent)
$enCours = file_exists($fichier_verrou_sauvegarde);
$dejaDemande = file_exists($fichier_arret_sauvegarde);

if ($enCours && !$dejaDemande) {
    @file_put_contents($fichier_arret_sauvegarde, date('d/m/Y H:i:s') . ' — arrêt demandé');
}

// Réponse HTML (ignorée par la requête XMLHttpRequest ; utile si accès direct à la page)
$titre = $enCours ? 'Arrêt demandé' : 'Aucun inventaire en cours';
echo '<!DOCTYPE html>' . PHP_EOL;
echo '<html>' . PHP_EOL;
echo '    <head>' . PHP_EOL;
echo '        <title>' . $titre . '</title>' . PHP_EOL;
echo '        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . PHP_EOL;
// Anti-cache de la feuille de style : suffixe ?v= basé sur le filemtime
$Version_style = versionCacheFichiers(array(__DIR__ . '/../../styles/Global_style.css'));
echo '        <link rel="stylesheet" href="/app/styles/Global_style.css' . $Version_style . '" type="text/css" media="screen" />' . PHP_EOL;
echo '    </head>' . PHP_EOL;
// En-tête commun : la page est vue en accès direct uniquement
// (la requête XHR de Demander_Arret ignore le HTML), sans bouton de
// retour : l'onglet « Sauvegarde des paramètres » y ramène
echo '    <body>' . PHP_EOL;
echo enteteCommun('Sauvegarde des paramètres');
echo '        <h1> ' . $titre . ' </h1>' . PHP_EOL;
if ($enCours) {
    echo '        <p> ' . ($dejaDemande ? "Un arrêt a déjà été demandé : l'inventaire s'arrêtera à la fin du datapoint en cours." : "La demande d'arrêt a été enregistrée : l'inventaire s'arrêtera à la fin du datapoint en cours.") . ' </p>' . PHP_EOL;
    echo '        <p> Les données déjà collectées seront exportées dans le CSV. </p>' . PHP_EOL;
} else {
    echo '        <p> Aucun inventaire n\'est en cours : rien à arrêter. </p>' . PHP_EOL;
}
echo '    </body>' . PHP_EOL;
echo '</html>' . PHP_EOL;

?>
