<?php

/**
 * =====================================================================
 *  Loi_Eau_Equation.php - Équation et paramètres de la loi d'eau
 *
 *  Ce fichier regroupe tout ce qui définit l'équation de la loi d'eau
 *  (courbe de chauffage du régulateur Siemens RVS21, reconstruite depuis
 *  le diagramme D02 de son manuel Siemens) afin qu'une modification de
 *  l'équation ou de ses paramètres se fasse ici, et uniquement ici.
 *  Elle est écrite en texte mathématique simple, et sa forme
 *  est TOTALEMENT LIBRE : l'application évalue l'équation telle qu'elle
 *  est écrite, sans hypothèse sur sa structure.
 *
 *  Documentation complète : documentation/Loi_Eau.md
 * =====================================================================
 */

// Inclusion de l'utilitaire d'évaluation des expressions mathématiques
include_once __DIR__ . '/Expression_Math.php';

// ============================ LIGNES DE PARAMÈTRES DE LA PAC ============================

// Numéros de ligne des paramètres de l'équation dans le menu de la PAC
// (notice d'installation Atlantic Alféa Extensa duo 1435-FR et inventaire
// des paramètres du régulateur, cf. documentation/Loi_Eau.md)
$Ligne_Pente = 720;                              // Ligne 720 : Pente de la courbe de chauffe
$Ligne_Translation = 721;                        // Ligne 721 : Translation (décalage) de la courbe de chauffe
$Ligne_Temperature_exterieure = 8700;            // Ligne 8700 : Température extérieure (diagnostic)
$Ligne_Consigne_ambiance_confort = 710;          // Ligne 710 : Consigne d'ambiance de confort
$Ligne_Consigne_ambiance_reduite = 712;          // Ligne 712 : Consigne d'ambiance réduite
$Ligne_Consigne_ambiance_horsgel = 714;          // Ligne 714 : Consigne d'ambiance hors gel

// ============================ PLAGES ET PAS DE RÉGLAGE ============================

// Plages de réglage et pas des paramètres de la loi d'eau
// (notice d'installation Alféa Extensa duo 1435-FR, tableau des paramètres p.36)
$Pente_mini = 0.1;                                    // Ligne 720 : pente mini
$Pente_maxi = 4;                                      // Ligne 720 : pente maxi
$Pente_pas = 0.02;                                    // Ligne 720 : incrément de réglage
$Translation_mini = -4.5;                             // Ligne 721 : translation mini (°C)
$Translation_maxi = 4.5;                              // Ligne 721 : translation maxi (°C)
$Translation_pas = 0.5;                               // Ligne 721 : incrément de réglage (°C)

// ============================ ÉQUATION DE LA LOI D'EAU ============================

// Équation de la loi d'eau, modifiable ICI sans toucher à aucun autre code.
// Elle s'écrit comme une phrase mathématique, avec les opérateurs
// + - * / ^ (et des parenthèses) ; le point sert de séparateur décimal.
// Sa forme est totalement libre : l'ajustement des coefficients conseillés
// (minimax numérique) évalue l'équation telle qu'elle est écrite.
//
// Variables disponibles dans l'équation :
//   - temperature_exterieure : température extérieure (ligne 8700), en °C
//   - consigne_ambiance      : consigne d'ambiance active (ligne 710 confort,
//                              712 réduite, 714 hors gel), en °C — pivot de la courbe
//   - pente                  : Pente de la loi d'eau (ligne 720)
//   - translation            : Translation / décalage de la loi d'eau (ligne 721), en °C
//
// Équation actuelle (estimée depuis le diagramme D02 du manuel Siemens) :
//   T° départ = consigne d'ambiance + translation + 20 × pente × ((consigne d'ambiance − température extérieure) / 20) ^ 0.75
$Equation_loi_eau = 'consigne_ambiance + translation + 20 * pente * ((consigne_ambiance - temperature_exterieure) / 20) ^ 0.75';

// Bornes de tracé des courbes sur le graphique et plage d'ajustement minimax
$Points_courbe_theorique = 31;                        // Points des courbes affichées sur le graphique
$T_ext_graphe_mini = -20;                             // Borne gauche du graphique (°C) : les courbes y démarrent
$T_ext_graphe_maxi = 40;                              // Borne droite du graphique (°C) : les courbes y sont tracées jusqu'ici
$T_ext_ajustement_mini = -10;                         // Borne basse de la plage d'ajustement minimax (°C)
$T_ext_ajustement_maxi = 20;                          // Borne haute de la plage d'ajustement minimax (°C)

/**
 * Température de départ calculée par l'équation de la loi d'eau définie
 * ci-dessus ($Equation_loi_eau). C'est la seule implémentation de l'équation :
 * toute modification se fait dans la variable $Equation_loi_eau.
 * Quand la température extérieure atteint la consigne d'ambiance, le terme de
 * chauffage s'annule et la température de départ vaut consigne + translation.
 *
 * @param float $temperature_exterieure  Température extérieure (ligne 8700) en °C
 * @param float $consigne_ambiance       Consigne d'ambiance active (ligne 710 / 712 / 714) en °C
 * @param float $pente                   Pente de la loi d'eau (ligne 720)
 * @param float $translation             Translation de la loi d'eau (ligne 721) en °C
 * @return float                         Température de départ théorique en °C
 */
function Temperature_depart_loi_eau($temperature_exterieure, $consigne_ambiance, $pente, $translation) {

      global $Equation_loi_eau;

      // Variables transmises à l'équation : les quatre variables de la loi d'eau
      $variables = array(     'temperature_exterieure'   => $temperature_exterieure,
                              'consigne_ambiance'        => $consigne_ambiance,
                              'pente'                    => $pente,
                              'translation'              => $translation );

      // Évaluateur de l'équation, mis en cache : la découpe de l'expression
      // n'est faite qu'une fois, les évaluations sont ensuite immédiates
      $evaluateur = obtenirEvaluateurExpressionMath($Equation_loi_eau);

      $resultat = $evaluateur->evaluer($variables);

      // Quand il fait plus chaud dehors que la consigne d'ambiance, la
      // puissance d'un nombre négatif est indéfinie : l'équation est alors
      // évaluée à la neutralité (température extérieure = consigne d'ambiance),
      // où le terme de chauffage s'annule — la température de départ vaut
      // consigne d'ambiance + translation. C'est le comportement du régulateur.
      if (!is_finite($resultat)):
            $variables['temperature_exterieure'] = $consigne_ambiance;
            $resultat = $evaluateur->evaluer($variables);
      endif;

      return $resultat;
}

?>
