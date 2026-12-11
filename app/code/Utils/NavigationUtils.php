<?php

/**
 * =====================================================================
 *  NavigationUtils.php - En-tête commun et onglets de l'application
 *
 *  Toutes les pages configurées partagent le MÊME en-tête, rendu par la
 *  fonction enteteCommun() :
 *  - la marque « PAC », simple libellé non cliquable (l'onglet « Accueil »
 *    fait déjà le travail) ;
 *  - la barre d'onglets (un onglet ouvre la page de configuration de sa
 *    fonctionnalité : c'est depuis cette page qu'on la lance) ;
 *  - le sélecteur de thème sombre / clair (Theme_script.js).
 *
 *  L'onglet ACTIF est passé en paramètre (libellé exact de l'onglet).
 *  L'assistant d'installation appelle enteteCommun(null) : navigation
 *  allégée, marque seule sans onglets — sans configuration, les graphes,
 *  la sauvegarde et les réglages ne sont pas utilisables.
 *
 *  Fonctions disponibles :
 *  - ongletsNavigation() : Liste des onglets de l'application (libellé => URL)
 *  - enteteCommun() : HTML de l'en-tête commun (marque, onglets, sélecteur
 *    de thème), onglet actif en paramètre
 *  - baliseScriptTheme() : Balise <script> de Theme_script.js à inclure en
 *    tête de chaque page (anti-cache via CacheUtils.php)
 * =====================================================================
 */

/**
 * Liste des onglets de l'application : libellé => URL de la page
 * de configuration de l'onglet. Un tableau PHP déclaré ici : toute nouvelle
 * fonctionnalité s'ajoute à UN seul endroit, toutes les pages suivent.
 *
 * @return array Tableau « libellé de l'onglet » => « URL de sa page »
 */
function ongletsNavigation(): array
{
    return array(
        'Accueil'                     => '/public/index.php',
        'Graphe historique'           => '/app/code/Graphe_Historique/Page_Parametrage.php',
        'Loi d\'eau'                  => '/app/code/Graphe_loi_eau/Page_Parametrage.php',
        'Sauvegarde des paramètres'   => '/app/code/Sauvegarde_Parametres/Page_Sauvegarde.php',
        'Réglages'                    => '/app/code/Parametres/Page_Reglages.php',
    );
}

/**
 * Retourne le HTML de l'en-tête commun à toutes les pages configurées :
 * marque « PAC » (libellé non cliquable), barre d'onglets avec l'onglet
 * actif mis en valeur, et bouton de bascule du thème (Theme_script.js).
 *
 * L'en-tête est allégé (marque et sélecteur de thème seuls, sans onglets)
 * quand l'onglet actif vaut null : c'est le cas de l'assistant d'installation,
 * seule page accessible tant que la configuration n'existe pas.
 *
 * @param string|null $onglet_actif Libellé de l'onglet actif, ou null pour un en-tête allégé
 * @return string Le HTML de l'en-tête commun
 */
function enteteCommun(?string $onglet_actif): string
{
    $html = '<header class="Entete">' . PHP_EOL;
    $html .= '    <span class="Marque">PAC</span>' . PHP_EOL;

    if ($onglet_actif !== null) {
        $html .= '    <nav class="Onglets">' . PHP_EOL;
        foreach (ongletsNavigation() as $libelle => $url) {
            $classe = 'Onglet';
            if ($libelle === $onglet_actif) {
                $classe .= ' Onglet_Actif';
            }
            $html .= '        <a class="' . $classe . '" href="' . $url . '">' . htmlspecialchars($libelle) . '</a>' . PHP_EOL;
        }
        $html .= '    </nav>' . PHP_EOL;
    }

    // Sélecteur de thème : le libellé et le title sont remplis par
    // Theme_script.js selon le thème en vigueur (les deux libellés ici ne
    // s'affichent jamais : le script les réécrit au chargement)
    $html .= '    <button type="button" class="Bouton_Theme">☀ Thème clair</button>' . PHP_EOL;
    $html .= '</header>' . PHP_EOL;

    return $html;
}

/**
 * Retourne la balise <script> de Theme_script.js, à inclure dans le <head>
 * de chaque page : le script y applique le thème mémorisé AVANT le premier
 * rendu (aucun flash de mauvaise couleur). Le suffixe ?v= basé sur le
 * filemtime (fonction partagée CacheUtils.php) force le
 * rechargement du script quand il change.
 *
 * @return string La balise <script> de Theme_script.js (avec anti-cache)
 */
function baliseScriptTheme(): string
{
    include_once __DIR__ . '/CacheUtils.php';
    $version = versionCacheFichiers(array(__DIR__ . '/../../scripts/Theme_script.js'));
    return '<script type="text/javascript" src="/app/scripts/Theme_script.js' . $version . '"></script>' . PHP_EOL;
}

?>
