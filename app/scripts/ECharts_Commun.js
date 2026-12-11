/**
 * =====================================================================
 *  ECharts_Commun.js - Thèmes ECharts de l'application
 *
 *  Ce script déclare les DEUX thèmes partagés par tous les graphes
 *  (« Graphe historique » et « Loi d'eau ») :
 *  - 'pac'       : thème SOMBRE (identité de l'application) ;
 *  - 'pac-clair' : thème CLAIR, pensé pour l'impression papier (axes,
 *                  repères, légende, zoom, toolbox et infobulle y passent
 *                  en tons foncés sur fond clair).
 *
 *  La palette des SÉRIES est commune aux deux thèmes : les couleurs des
 *  courbes ne changent pas, seul l'habillage (axes, textes, infobulle)
 *  suit le thème de la page.
 *
 *  Fonctions exposées :
 *  - echarts.initPac(element, options) : initialise un graphe avec le
 *    thème correspondant au thème de la page (attribut data-theme posé
 *    par Theme_script.js) ;
 *  - themePacActif() : nom du thème ECharts en vigueur.
 *
 *  Les pages reconstruisent leur graphe à l'événement « pac-theme-change »
 *  (émis par Theme_script.js à chaque bascule ☀/🌙) pour appliquer le
 *  nouveau thème immédiatement.
 * =====================================================================
 */

(function (window, document) {

        'use strict';

        // Palette des séries, commune aux deux thèmes : les couleurs des
        // courbes restent les mêmes sur papier comme à l'écran
        var palette_series = [ '#42a5f5',   // bleu clair
                               '#9ccc65',   // vert doux
                               '#ef5350',   // rouge doux
                               '#ffca28',   // ambre
                               '#ab47bc',   // violet
                               '#26c6da',   // cyan
                               '#ff7043',   // orange
                               '#7e57c2',   // indigo
                               '#ec407a',   // rose
                               '#8d6e63',   // brun
                               '#cfd8dc'];  // gris bleuté

        /**
         * Construit la configuration complète d'un thème à partir de ses
         * couleurs d'habillage (axes, textes, grilles, infobulle, zoom,
         * barre d'outils) : les deux thèmes partagent la même structure,
         * seules les teintes changent.
         *
         * @param {Object} habillage - Couleurs du thème (texte, texte_discret,
         *                              bordure, grille, axe, infobulle, zoom)
         * @returns {Object} La configuration du thème, prête pour registerTheme
         */
        function construireTheme(habillage) {

                // Styles communs des trois types d'axes utilisés
                var style_axe = {
                        axisLine: { lineStyle: { color: habillage.axe } },
                        axisTick: { lineStyle: { color: habillage.axe } },
                        axisLabel: { color: habillage.texte_discret },
                        nameTextStyle: { color: habillage.texte_discret },
                        splitLine: { lineStyle: { color: habillage.grille } }
                };

                return {
                        color: palette_series,

                        // Fond transparent : celui de la page reste visible
                        backgroundColor: 'transparent',

                        textStyle: {
                                color: habillage.texte,
                                fontFamily: 'Arial'
                        },

                        title: {
                                textStyle: {
                                        color: habillage.texte,
                                        fontSize: 17,
                                        fontWeight: 'bold'
                                }
                        },

                        legend: {
                                textStyle: { color: habillage.texte_discret },
                                inactiveColor: habillage.texte_discret,
                                // Panneau de la légende FLOTTANTE (loi d'eau) : opaque sur la zone du graphe
                                backgroundColor: habillage.panneau_legende,
                                borderColor: habillage.bordure,
                                pageIconColor: '#42a5f5',
                                pageIconInactiveColor: habillage.texte_discret,
                                pageTextStyle: { color: habillage.texte_discret }
                        },

                        // Application du style d'axe à chaque type d'axe utilisé
                        categoryAxis: style_axe,
                        valueAxis: style_axe,
                        timeAxis: style_axe,

                        // Curseur de zoom sous le graphe : suit l'habillage. Le
                        // remplissage de la SÉLECTION (fenêtre zoomée) est une
                        // couleur de thème : assez opaque pour rester visible
                        // en mode clair
                        dataZoom: {
                                borderColor: habillage.bordure,
                                fillerColor: habillage.zoom_selection,
                                // Rectangle tracé quand on zoome à la souris via le bouton
                                // « Zoom » de la barre d'outils : sans cette clé de thème,
                                // ECharts peint avec son défaut quasi invisible sur fond clair
                                brushStyle: { color: habillage.zoom_selection },
                                handleStyle: { color: '#1e88e5' },
                                moveHandleStyle: { color: '#1e88e5' },
                                textStyle: { color: habillage.texte_discret }
                        },

                        // Icônes de la barre d'outils (zoom, réinitialiser)
                        toolbox: {
                                iconStyle: { borderColor: habillage.texte_discret }
                        },

                        // Ligne de visée du tooltip : suit la couleur des axes
                        axisPointer: {
                                lineStyle: { color: habillage.axe }
                        },

                        // Infobulle : contrastée avec le fond du thème
                        tooltip: {
                                backgroundColor: habillage.infobulle_fond,
                                borderColor: habillage.bordure,
                                borderWidth: 1,
                                textStyle: {
                                        color: habillage.infobulle_texte
                                },
                                extraCssText: 'box-shadow: 4px 4px 8px rgba(0,0,0,0.5); border-radius: 4px;'
                        }
                };
        }

        // Thème SOMBRE « pac » : habillage clair sur fond sombre (identité
        // historique de l'application, page de fond Global_style.css)
        window.echarts.registerTheme('pac', construireTheme({
                texte:             '#ececec',
                texte_discret:     '#cccccc',
                bordure:           '#888888',
                grille:            'rgba(255, 255, 255, 0.12)',
                axe:               '#bbbbbb',
                zoom_selection:    'rgba(66, 165, 245, 0.25)',
                panneau_legende:   'rgba(35, 35, 35, 0.75)',
                infobulle_fond:    'rgba(42, 47, 54, 0.95)',
                infobulle_texte:   '#ececec'
        }));

        // Thème CLAIR « pac-clair » : habillage foncé sur fond clair, calibré
        // pour l'impression papier
        window.echarts.registerTheme('pac-clair', construireTheme({
                texte:             '#1d232b',
                texte_discret:     '#4a5560',
                bordure:           '#9aa7b4',
                grille:            'rgba(0, 0, 0, 0.12)',
                axe:               '#4a5560',
                zoom_selection:    'rgba(30, 136, 229, 0.45)',     //Nettement visible sur fond clair (impression papier)
                panneau_legende:   'rgba(255, 255, 255, 0.85)',
                infobulle_fond:    'rgba(255, 255, 255, 0.96)',
                infobulle_texte:   '#1d232b'
        }));

        /**
         * Nom du thème ECharts correspondant au thème actuel de la page :
         * 'pac-clair' si l'attribut data-theme vaut « clair », 'pac' sinon
         * (sombre par défaut, même avant la première pose de l'attribut).
         *
         * @returns {string} Le nom du thème ECharts à utiliser
         */
        function themePacActif() {
                return (document.documentElement.getAttribute('data-theme') === 'clair') ? 'pac-clair' : 'pac';
        }

        /**
         * Initialise un graphe ECharts avec le thème correspondant au thème
         * de la page — remplace echarts.init(element, 'pac', ...) dans les
         * pages : la bascule du thème se fait ici, au seul endroit qui
         * connaît les deux thèmes.
         *
         * @param {HTMLElement} element - Le conteneur du graphe
         * @param {Object} options - Les options d'initialisation (renderer...)
         * @returns {Object} L'instance ECharts initialisée
         */
        function initPac(element, options) {
                return window.echarts.init(element, themePacActif(), options || {});
        }

        // Exposition des deux fonctions partagées
        window.themePacActif = themePacActif;
        window.echarts.initPac = initPac;

}(window, document));
