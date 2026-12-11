/**
 * =====================================================================
 *  Theme_script.js - Bascule du thème sombre / clair de l'application
 *
 *  Script commun à toutes les pages :
 *  - le thème choisi est mémorisé dans le localStorage du navigateur
 *    (clé « pac-theme ») : il est réappliqué tel quel à la prochaine visite ;
 *  - le thème en vigueur est posé sur <html> via l'attribut data-theme
 *    (« sombre » par défaut, « clair » en surcharge) : toutes les couleurs
 *    de la charte sont des variables CSS déclarées dans Global_style.css ;
 *  - le bouton de bascule porte la classe Bouton_Theme dans l'en-tête commun
 *    (NavigationUtils.php) : le clic est intercepté par délégation sur
 *    document, le bouton peut donc être rendu n'importe où dans la page.
 * =====================================================================
 */

(function (window, document) {

        'use strict';

        // Clé du localStorage et valeur du thème par défaut (identité sombre)
        var CLE_THEME = 'pac-theme';
        var THEME_DEFAUT = 'sombre';

        /**
         * Lit le thème mémorisé dans le localStorage.
         * Un localStorage indisponible (refus, navigation privée stricte)
         * retombe sur le thème par défaut : la bascule reste utilisable.
         *
         * @returns {string} Le thème en vigueur (« sombre » ou « clair »)
         */
        function lireTheme() {
                try {
                        var theme = window.localStorage.getItem(CLE_THEME);
                        return (theme === 'clair') ? 'clair' : THEME_DEFAUT;
                } catch (erreur) {
                        return THEME_DEFAUT;
                }
        }

        /**
         * Applique un thème : attribut data-theme sur <html>, libellé du (ou
         * des) bouton(s) de bascule mis à jour, mémorisation localStorage.
         *
         * @param {string} theme - Le thème à appliquer (« sombre » ou « clair »)
         * @param {boolean} memoriser - true pour écrire le choix dans le localStorage
         * @returns {void}
         */
        function appliquerTheme(theme, memoriser) {
                document.documentElement.setAttribute('data-theme', theme);
                var boutons = document.querySelectorAll('.Bouton_Theme');
                var i = 0;
                for (i; i < boutons.length; i += 1) {
                        boutons[i].innerHTML = (theme === 'clair') ? '🌙 Thème sombre' : '☀ Thème clair';
                        boutons[i].setAttribute('title', (theme === 'clair') ? 'Passer en thème sombre' : 'Passer en thème clair');
                }
                if (memoriser) {
                        try {
                                window.localStorage.setItem(CLE_THEME, theme);
                        } catch (erreur) {
                                // Mémorisation impossible : le thème reste appliqué pour cette page uniquement
                        }
                }
        }

        /**
         * Bascule entre les deux thèmes et mémorise le choix.
         *
         * @returns {void}
         */
        function basculerTheme() {
                var theme = (document.documentElement.getAttribute('data-theme') === 'clair') ? 'sombre' : 'clair';
                appliquerTheme(theme, true);

                // Les graphes ECharts se reconstruisent avec le nouveau thème :
                // les pages de graphes écoutent cet
                // événement et relancent leur construction via initPac()
                document.dispatchEvent(new CustomEvent('pac-theme-change'));
        }

        // Thème appliqué dès le chargement du script (inclus en tête de page :
        // le rendu part directement avec les bonnes couleurs, sans flash)
        appliquerTheme(lireTheme(), false);

        // Interception des clics par délégation : tout bouton .Bouton_Theme
        // bascule le thème, où qu'il soit rendu dans la page
        document.addEventListener('click', function (evenement) {
                var cible = evenement.target;
                while (cible && cible !== document) {
                        if (cible.className && ('' + cible.className).indexOf('Bouton_Theme') !== -1) {
                                evenement.preventDefault();
                                basculerTheme();
                                return;
                        }
                        cible = cible.parentNode;
                }
        });

}(window, document));
