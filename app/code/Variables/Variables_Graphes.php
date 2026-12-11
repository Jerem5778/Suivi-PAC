<?php

/**
 * =====================================================================
 *  Variables_Graphes.php - Configuration des bibliothèques JavaScript pour les graphiques
 *
 *  Ce fichier définit les chemins vers les bibliothèques JavaScript nécessaires
 *  pour l'affichage des graphiques Apache ECharts.
 *
 *  Bibliothèques utilisées :
 *  - Apache ECharts : bibliothèque de graphiques interactifs sous licence
 *    Apache 2.0 (usage, modification, redistribution et usage commercial
 *    totalement libres)
 * =====================================================================
 */

// Emplacement des fichiers scripts
$Echarts = '/app/libraries/Graphes/echarts.min.js';                // Bibliothèque Apache ECharts v5.6.0 (licence Apache 2.0)

// Anti-cache : la version change dès qu'un fichier de style ou de script est modifié.
// Les liens des pages de graphiques suffixent leurs feuilles de style et scripts avec
// cette version, pour forcer le navigateur à recharger les fichiers mis à jour
// (sinon, un CSS obsolète peut rester en cache et casser la mise en page du graphe).
// Le calcul du suffixe est partagé (CacheUtils.php) : il est aussi utilisé par la
// page d'index pour ses feuilles de style.
include_once __DIR__ . '/../Utils/CacheUtils.php';
$Fichiers_versions = array(        __DIR__ . '/../../styles/Global_style.css',
                                    __DIR__ . '/../../styles/Graphe_historique_style.css',
                                    __DIR__ . '/../../styles/Graphe_loi_eau_style.css',
                                    __DIR__ . '/../../scripts/ECharts_Commun.js',
                                    __DIR__ . '/../../libraries/Graphes/echarts.min.js');
$Version_cache = versionCacheFichiers($Fichiers_versions);

?>
