<?php

/**
 * =====================================================================
 *  Donnees_loi_eau.php - Récupération des données pour la loi d'eau
 *
 *  Ce script récupère les données nécessaires pour tracer la loi d'eau (courbe de
 *  régulation de la température de départ en fonction de la température extérieure).
 *
 *  Données récupérées :
 *  - Date du relevé (champ01) - pour ordonner chronologiquement et dater les configurations
 *  - Température extérieure (champ12)
 *  - Température de départ (champ14)
 *  - Pente et Translation de la loi d'eau (champ07, champ08) : réglages en cours
 *    (lignes 720 / 721 du régulateur)
 *  - Consigne ambiante actuelle (champ09)
 *
 *  Filtres appliqués : 11 filtres PARAMÉTRABLES composés sur la page dédiée
 *  (dont le filtre jours de la semaine)
 *  (Filtres_Loi_Eau.php) et réutilisés via des recettes. Le graphe lit la
 *  recette ACTIVE (pointeur recette_active.json écrit par la page dédiée,
 *  aucune donnée de filtre ne transite dans les formulaires) : la recette
 *  standard fournit les valeurs par défaut. Chaque colonne vient
 *  de la liste blanche de Recettes_Loi_Eau.php et chaque valeur est liée à une
 *  REQUÊTE PRÉPARÉE (jamais d'interpolation de saisie).
 *
 *  Paramètres actuels de la PAC :
 *  En plus des configurations de la période, le DERNIER relevé de la base
 *  (sans restriction de période ni filtre) fournit les réglages ACTUELS de
 *  la PAC (Pente / Translation / consigne). Ils sont affichés dans le panneau
 *  d'analyse et comparés aux coefficients recommandés : égaux (à l'epsilon
 *  près), un message de conformité est affiché et la courbe verte avec les
 *  réglages conseillés est masquée ; divergents, la recommandation reste
 *  affichée, accompagnée d'un message de divergence.
 *
 *  Gestion des changements de réglages :
 *  AUCUNE recherche de réglages n'est menée sur la période demandée :
 *  l'analyse est GLOBALE et UNIQUE. Un seul nuage de points (tous les relevés
 *  de la période), une seule droite du besoin, une seule courbe théorique,
 *  une seule courbe recommandée, un seul jeu de paramètres théoriques et un
 *  seul jeu de paramètres conseillés. La courbe « loi d'eau réglée » est
 *  UNIQUE : elle est calculée depuis les réglages ACTUELS de la PAC (derniers
 *  réglages valides en base), indépendamment de la période.
 *
 *  Pour chaque configuration, une régression linéaire (méthode des moindres carrés)
 *  calcule la "droite du besoin" : température de départ mesurée = f(température
 *  extérieure) -> loi d'eau dont la maison a réellement besoin avec ces réglages.
 *
 *  Coefficients conseillés - ajustement minimax numérique :
 *  La courbe de chauffage réelle du régulateur RVS21 a été reconstruite
 *  à partir du diagramme D02 de son manuel Siemens (cf.
 *  documentation/Loi_Eau.md) ; son équation et ses paramètres (lignes 720 /
 *  721 / 8700 / 710) sont définis dans le fichier dédié Loi_Eau_Equation.php :
 *      T°C départ = θc + Translation + 20 × Pente × ((θc − T_ext) / 20) ^ 0,75
 *  Les coefficients exacts sont ceux qui minimisent l'écart MAXIMAL entre cette
 *  courbe et la droite du besoin, sur une plage fixe de températures extérieures
 *  de −10 °C à +20 °C (ajustement minimax numérique : balayage puis
 *  raffinements successifs, indépendants de la forme de l'équation). La courbe
 *  exacte est affichée ("loi d'eau théorique") : elle reste dans un bandeau de
 *  ±écart maximal autour de la droite, c'est la meilleure
 *  approximation possible de cette droite par une courbe de la famille du
 *  régulateur. Les coefficients arrondis aux pas de réglage de la PAC
 *  (0,02 / 0,5 °C) forment la loi d'eau recommandée. Le résultat n'utilise pas
 *  les relevés de consigne PAC : il est insensible à l'influence d'ambiance
 *  (ligne 750), à l'adaptation de courbe et aux écrêtages (lignes 740 / 741).
 *
 *  Courbes affichées sur le graphique :
 *  - "Loi d'eau réglée dans la PAC" : courbe de chauffage calculée depuis les
 *    réglages en cours
 *  - "Loi d'eau théorique" : courbe de chauffage la plus proche de la droite du
 *    besoin, dans un bandeau de ±écart maximal (coefficients exacts du calcul)
 *  - "Loi d'eau recommandée" : courbe de chauffage calculée depuis les
 *    coefficients conseillés (coefficients exacts arrondis aux pas de réglage)
 *  Les courbes et la droite du besoin sont tracées sur toute la largeur du
 *  graphique, de la borne gauche ($T_ext_graphe_mini, −20 °C) à la borne
 *  droite ($T_ext_graphe_maxi, +40 °C).
 *
 *  Tooltip du graphe : la température de départ de chaque courbe, à la
 *  température extérieure sous la souris, est calculée pour chaque loi d'eau
 *  réglée (actuelle), la loi théorique, la loi recommandée et la droite du
 *  besoin — directement dans le navigateur (JavaScript) depuis les coefficients
 *  transmis au graphique dans le tableau $Analyse_loi_eau
 *
 *  Documentation complète : documentation/Loi_Eau.md
 * =====================================================================
 */

// Inclusion des variables MySQL
	include_once __DIR__ . '/../Variables/Variables_Donnees.php';
      include_once __DIR__ . '/../Variables/Variables_Graphes.php';
      include_once __DIR__ . '/../Utils/DatabaseUtils.php';

// Inclusion de l'équation de la loi d'eau et de ses paramètres (lignes 720 / 721 /
// 8700 / 710, plages et pas de réglage) : toute modification de l'équation, y compris
// de sa forme, se fait dans ce fichier dédié
include_once __DIR__ . '/Loi_Eau_Equation.php';

// Identification de la base (paramètres TABLE et DB du chargeur de
// configuration) : interrogée dans la requête et citée dans les messages d'erreur
$table = valeurConfiguration('parametre', 'TABLE');
$db = valeurConfiguration('parametre', 'DB');

// ============================ CONNEXION MySQL ============================

$dbb = obtenirConnexionMySQL();

// ============================ BORNAGE DE LA PÉRIODE AUX DATES DISPONIBLES ============================

// La période demandée (dates de début et de fin saisies librement, durée
// illimitée) est ramenée, si besoin, dans les dates
// réellement disponibles en base : chaque borne demandée au-delà est
// ajustée et l'ajustement JOURNALISÉ. Fonction partagée
// lireBornesDatesReleves() de DatabaseUtils.php.
include_once __DIR__ . '/../Utils/JournalUtils.php';

$Bornes_dates_loi_eau = lireBornesDatesReleves($dbb, $champ01, $table);

if ($Bornes_dates_loi_eau['mini'] !== null && $Date_Debut_Loieau_string < $Bornes_dates_loi_eau['mini'] . ' 00:00:00'):
      journaliser('Période loi d\'eau : date de début ramenée à la première date disponible en base ('
          . $Bornes_dates_loi_eau['mini'] . ')');
      $Date_Debut_Loieau_string = $Bornes_dates_loi_eau['mini'] . ' 00:00:00';
endif;

if ($Bornes_dates_loi_eau['maxi'] !== null && $Date_Fin_Loieau_string > $Bornes_dates_loi_eau['maxi'] . ' 23:59:59'):
      journaliser('Période loi d\'eau : date de fin ramenée à la dernière date disponible en base ('
          . $Bornes_dates_loi_eau['maxi'] . ')');
      $Date_Fin_Loieau_string = $Bornes_dates_loi_eau['maxi'] . ' 23:59:59';
endif;

// ============================ RECETTE ACTIVE DES FILTRES ============================

// Recette active : lue depuis le pointeur recette_active.json écrit par la
// page dédiée (Filtres_Loi_Eau.php) et VALIDÉE par Recettes_Loi_Eau.php — seule
// la période (dates de début et de fin) reste transmise par le formulaire de
// la page index, aucun filtre ne transite dans les formulaires
include_once __DIR__ . '/Recettes_Loi_Eau.php';

$Recette_active_loi_eau = lireRecetteActive();
$Resume_filtres_loi_eau = resumerFiltresActifs($Recette_active_loi_eau['recette']);

// La recette ACTIVE (désignée par l'utilisateur, celle qui s'ouvre) est
// journalisée au lancement du graphe
journaliser('Graphe loi d\'eau : recette active « ' . $Recette_active_loi_eau['recette']['nom'] . ' » ('
    . $Recette_active_loi_eau['id'] . ') — ' . count($Resume_filtres_loi_eau) . ' filtre(s) actif(s)');

// ============================ REQUÊTE LOI D'EAU ============================

// Requête PRÉPARÉE de récupération des données pour la loi d'eau :
// les filtres actifs de la recette y sont traduits en conditions SQL par
// construireConditionsLoiEau() (Recettes_Loi_Eau.php) — chaque colonne vient de
// la liste blanche définirFiltresLoiEau(), chaque valeur est un paramètre « ? »
// lié par mysqli (jamais d'interpolation de chaîne)
// Les champs champ01 (date du relevé), champ07 (Pente), champ08 (Translation) et
// champ09 (consigne ambiante actuelle) sont récupérés en plus pour dater les
// configurations et calculer les coefficients
// Le tri chronologique permet de dater chaque combinaison de réglages
$Conditions_filtres = construireConditionsLoiEau($Recette_active_loi_eau['recette']['filtres']);

$requete_LoiEau = "SELECT $champ01, $champ07, $champ08, $champ09, $champ12, $champ14
                        FROM $table
                        WHERE $champ01 BETWEEN ? AND ?";

if ($Conditions_filtres['sql'] !== ''):
      $requete_LoiEau .= "
                        AND " . $Conditions_filtres['sql'];
endif;

$requete_LoiEau .= "
                        ORDER BY $champ01 ASC";

// Exécution par la fonction partagée de DatabaseUtils.php :
// la préparation, la liaison des paramètres (période puis valeurs des filtres
// actifs), l’exécution et le tracage des échecs y sont écrits une seule fois
// pour tous les appelants (marqueurs « ? » jamais interpolés).
// En cas d’échec : l’erreur est historisée par la fonction, le
// message reste affiché à l’écran et le script s’arrête proprement.
$resultat = executerRequetePreparee($dbb, $requete_LoiEau, 'ss' . $Conditions_filtres['types'],
      array_merge(array($Date_Debut_Loieau_string, $Date_Fin_Loieau_string), $Conditions_filtres['valeurs']),
      'Erreur lors de la récupération des données de températures de la table "' . $table . '" de la base de données "' . $db . '"');

if ($resultat === null):
      fermerConnexionMySQL($dbb);
      exit;
endif;

// ============================ TRAITEMENT DES DONNÉES ============================

// Lecture de toutes les lignes de résultat sous forme de tuples :
// [date, température extérieure, température de départ, pente, translation, consigne ambiante]
$Lignes_LoiEau = array();

while($ligne = mysqli_fetch_array($resultat)):              // Bouclage temps qu'il y a une ligne de résultat

      $Lignes_LoiEau[] = array(     $ligne[$champ01],                // Date du relevé
                                    ((float)$ligne[$champ12]),      // Température extérieure
                                    ((float)$ligne[$champ14]),      // Température de départ
                                    $ligne[$champ07],               // Pente de la loi d'eau (ligne 720)
                                    $ligne[$champ08],               // Translation de la loi d'eau (ligne 721)
                                    ((float)$ligne[$champ09]) );    // Consigne ambiante actuelle

endwhile;

// Trace DEBUG : requête SQL exécutée (espaces multiples compactées
// pour rester lisible dans le journal) et nombre de relevés ramenés par les filtres
journaliser('Requête loi d\'eau exécutée : ' . compacterRequeteSql($requete_LoiEau)
    . ' — ' . count($Lignes_LoiEau) . ' relevé(s) ramené(s)', 'DEBUG');

// ============================ PARAMÈTRES ACTUELS DE LA PAC ============================

// Derniers paramètres de la loi d'eau disponibles en base de données, SANS
// restriction de période ni filtre de recette : ce sont les réglages ACTUELS
// de la PAC (ceux du dernier relevé importé), et non plus les réglages de la
// période analysée. Le panneau d'analyse les affiche et les compare aux
// coefficients recommandés : s'ils sont identiques, la courbe verte et les
// paramètres recommandés ne sont plus affichés, seul un message de conformité
// reste ; s'ils divergent, la recommandation reste affichée, accompagnée d'un
// message de divergence.
// Les lignes dont la Pente ou la consigne vaut 0 sont EXCLUES : certaines
// lignes importées portent des 0 (relevés partiels du fichier CSV), et la
// toute dernière ligne de la base pouvait ainsi donner trois paramètres à 0
$requete_reglages_actuels = "SELECT $champ01, $champ07, $champ08, $champ09
                        FROM $table
                        WHERE $champ07 > 0 AND $champ09 > 0
                        ORDER BY $champ01 DESC
                        LIMIT 1";

$resultat_reglages_actuels = executerRequetePreparee($dbb, $requete_reglages_actuels, '', array(),
      'Erreur lors de la récupération des derniers réglages de la loi d\'eau de la table "' . $table . '" de la base de données "' . $db . '"');

$Reglages_actuels_loi_eau = null;

if ($resultat_reglages_actuels !== null):

      $ligne_reglages_actuels = mysqli_fetch_array($resultat_reglages_actuels);

      if ($ligne_reglages_actuels !== null):
            $Reglages_actuels_loi_eau = array(    'pente'          => (float)$ligne_reglages_actuels[$champ07],
                                                'translation'    => (float)$ligne_reglages_actuels[$champ08],
                                                'consigne'       => (float)$ligne_reglages_actuels[$champ09],
                                                'date'           => date_format(new DateTime($ligne_reglages_actuels[$champ01]), 'd/m/Y H\\hi') );
      endif;

      mysqli_free_result($resultat_reglages_actuels);

endif;

// Trace DEBUG : derniers réglages lus en base (réglages actuels de la PAC)
// avec l'horodatage du relevé utilisé
journaliser('Graphe loi d\'eau : derniers réglages en base' . ($Reglages_actuels_loi_eau !== null
    ? ' — Pente ' . $Reglages_actuels_loi_eau['pente'] . ', Translation ' . $Reglages_actuels_loi_eau['translation']
      . ' °C, consigne ' . $Reglages_actuels_loi_eau['consigne'] . ' °C (relevé du ' . $Reglages_actuels_loi_eau['date'] . ')'
    : ' : aucun'), 'DEBUG');

// Aucune recherche de réglages n'est menée sur la période demandée :
// l'analyse est GLOBALE et UNIQUE — un seul nuage de points, une seule droite
// du besoin, une seule loi théorique, une seule loi recommandée, une seule loi
// réglée (celle des réglages ACTUELS de la PAC), un seul jeu de paramètres
// théoriques et un seul jeu de paramètres conseillés.


// ---------------------------- RÉGRESSIONS LINÉAIRES ----------------------------

/**
 * Calcul d'une régression linéaire par la méthode des moindres carrés,
 * pondérée ou non.
 *
 * @param array      $donnees  Nuage de points au format [[x, y], ...]
 * @param array|null $poids    Poids de chaque point (même taille que $donnees),
 *                            ou null pour une régression non pondérée (poids uniformes)
 * @return array|null          array('pente' => a, 'ordonnee' => b, 'r2' => R², 'points' => nombre)
 *                             ou null si le calcul est impossible (moins de 2 points utiles
 *                             ou abscisses toutes identiques)
 */
function Regression_lineaire($donnees, $poids = null) {

      $nombre_points = count($donnees);

      if ($nombre_points < 2):
            return null;
      endif;

      // Régression non pondérée si aucun poids n'est fourni
      if ($poids === null):
            $poids = array_fill(0, $nombre_points, 1);
      endif;

      $somme_poids = 0; $somme_x = 0; $somme_y = 0; $somme_xy = 0; $somme_x2 = 0; $somme_y2 = 0;

      foreach($donnees as $index => $point):
            $poids_point = $poids[$index];
            $somme_poids += $poids_point;
            $somme_x  += $poids_point * $point[0];
            $somme_y  += $poids_point * $point[1];
            $somme_xy += $poids_point * $point[0] * $point[1];
            $somme_x2 += $poids_point * $point[0] * $point[0];
            $somme_y2 += $poids_point * $point[1] * $point[1];
      endforeach;

      // Variance pondérée des x : si elle est nulle, tous les points ont la même abscisse
      $variance_x = $somme_x2 - ($somme_x * $somme_x) / $somme_poids;

      if ($variance_x == 0):
            return null;
      endif;

      // Pente et ordonnée à l'origine (droite des moindres carrés pondérée)
      $pente = ($somme_xy - ($somme_x * $somme_y) / $somme_poids) / $variance_x;
      $ordonnee = ($somme_y - $pente * $somme_x) / $somme_poids;

      // Coefficient de détermination R² pondéré
      $variance_y = $somme_y2 - ($somme_y * $somme_y) / $somme_poids;
      $r2 = 1;
      if ($variance_y != 0):
            $r2 = ($pente * $pente * $variance_x) / $variance_y;
      endif;

      return array('pente' => $pente, 'ordonnee' => $ordonnee, 'r2' => $r2, 'points' => $nombre_points);
}

/**
 * Coefficients (non arrondis) de la courbe de chauffage la plus proche de la
 * droite du besoin : ajustement minimax numérique (écart maximal
 * minimal), TOTALEMENT INDÉPENDANTE de la forme de l'équation.
 *
 * La courbe de chauffage est évaluée par l'équation de la loi d'eau telle
 * qu'elle est écrite dans Loi_Eau_Equation.php (fonction
 * Temperature_depart_loi_eau) : aucune hypothèse n'est faite sur sa forme.
 * La recherche se fait en deux temps, dans les plages de réglage de la PAC :
 *   1. balayage grossier des couples (Pente, Translation) ;
 *   2. raffinements successifs autour du meilleur candidat, la fenêtre de
 *      recherche étant resserrée de moitié à chaque itération.
 * Le critère est l'écart MAXIMAL entre la courbe et la droite du besoin sur
 * la plage d'ajustement (bornée à la température de neutralité où la droite
 * atteint la consigne d'ambiance : au-delà, la maison n'a plus besoin de
 * chauffage). Le résultat est approché à mieux que 0,0001 (Pente) et
 * 0,0001 °C (Translation), largement sous les pas de réglage de la PAC
 * (0,02 / 0,5 °C).
 *
 * @param array $droite_besoin      Droite du besoin : array('pente' => a, 'ordonnee' => b)
 * @param float $consigne_ambiante  Consigne d'ambiance θc (pivot de la courbe)
 * @param float $t_ext_mini         Borne basse de la plage d'ajustement (°C)
 * @param float $t_ext_maxi         Borne haute de la plage d'ajustement (°C)
 * @return array|null               array('pente' => ..., 'translation' => ..., 'ecart_max' => ...)
 *                                  en valeurs brutes (non arrondies), ou null si impossible
 */
function Coefficients_theoriques($droite_besoin, $consigne_ambiante, $t_ext_mini, $t_ext_maxi) {

      global $Pente_mini, $Pente_maxi, $Translation_mini, $Translation_maxi;

      $a = $droite_besoin['pente'];
      $b = $droite_besoin['ordonnee'];
      $c = $consigne_ambiante;

      // Une loi d'eau n'a de sens que si le besoin décroît quand il fait plus doux
      if ($a >= 0):
            return null;
      endif;

      // Plage d'ajustement : de la borne basse à la borne haute, bornée à la
      // température de neutralité (droite du besoin = consigne d'ambiance)
      $T_neutralite = ($c - $b) / $a;
      $T_basse = $t_ext_mini;
      $T_haute = min($t_ext_maxi, $T_neutralite);

      if ($T_haute <= $T_basse):
            return null;
      endif;

      // Températures extérieures d'échantillonnage de la plage d'ajustement :
      // en 13 points pour la recherche (rapide), en 101 points pour l'écart
      // maximal final (précis)
      $echantillons_recherche = array();
      for ($i = 0; $i <= 12; $i++):
            $echantillons_recherche[] = $T_basse + ($T_haute - $T_basse) * $i / 12;
      endfor;
      $echantillons_finaux = array();
      for ($i = 0; $i <= 100; $i++):
            $echantillons_finaux[] = $T_basse + ($T_haute - $T_basse) * $i / 100;
      endfor;

      // Écart maximal entre la courbe (équation de la loi d'eau) et la droite
      // du besoin, sur les températures extérieures données
      $ecart_maximal = function($pente, $translation, $temperatures) use ($a, $b, $c) {

            $ecart = 0;

            foreach ($temperatures as $T_ext):
                  $ecart = max($ecart, abs(Temperature_depart_loi_eau($T_ext, $c, $pente, $translation) - ($a * $T_ext + $b)));
            endforeach;

            return $ecart;
      };

      // 1. Balayage grossier des couples (Pente, Translation) dans les plages
      // de réglage de la PAC : 40 x 19 = 760 candidats
      $pas_pente = ($Pente_maxi - $Pente_mini) / 40;
      $pas_translation = ($Translation_maxi - $Translation_mini) / 18;

      $meilleure_pente = null;
      $meilleure_translation = null;
      $meilleur_ecart = INF;

      for ($i = 0; $i <= 40; $i++):
            for ($j = 0; $j <= 18; $j++):

                  $pente = $Pente_mini + $pas_pente * $i;
                  $translation = $Translation_mini + $pas_translation * $j;
                  $ecart = $ecart_maximal($pente, $translation, $echantillons_recherche);

                  if ($ecart < $meilleur_ecart):
                        $meilleur_ecart = $ecart;
                        $meilleure_pente = $pente;
                        $meilleure_translation = $translation;
                  endif;

            endfor;
      endfor;

      // 2. Raffinements successifs : autour du meilleur candidat, la fenêtre
      // de recherche est resserrée de moitié à chaque itération, sur 5 x 5
      // candidats. Après 20 itérations, la résolution est de l'ordre du
      // millionième des plages de réglage.
      for ($iteration = 0; $iteration < 20; $iteration++):

            $pas_pente = $pas_pente / 2;
            $pas_translation = $pas_translation / 2;

            for ($i = -2; $i <= 2; $i++):
                  for ($j = -2; $j <= 2; $j++):

                        $pente = max($Pente_mini, min($Pente_maxi, $meilleure_pente + $pas_pente * $i));
                        $translation = max($Translation_mini, min($Translation_maxi, $meilleure_translation + $pas_translation * $j));
                        $ecart = $ecart_maximal($pente, $translation, $echantillons_recherche);

                        if ($ecart < $meilleur_ecart):
                              $meilleur_ecart = $ecart;
                              $meilleure_pente = $pente;
                              $meilleure_translation = $translation;
                        endif;

                  endfor;
            endfor;

      endfor;

      // Écart maximal final, mesuré précisément (101 points) sur la plage
      $ecart_max_final = $ecart_maximal($meilleure_pente, $meilleure_translation, $echantillons_finaux);

      return array('pente' => $meilleure_pente, 'translation' => $meilleure_translation, 'ecart_max' => $ecart_max_final);
}

// ============================ ANALYSE GLOBALE UNIQUE ============================

// Quelle que soit la quantité de réglages détectés sur la période, l'analyse est
// GLOBALE et UNIQUE :
// - un seul nuage de points (TOUS les relevés de la période, sans distinction de
//   réglage) et une seule droite du besoin (régression sur ce nuage unique),
// - une seule loi d'eau théorique et une seule loi d'eau recommandée, calculées
//   par ajustement minimax numérique sur cette droite unique,
// - un seul jeu de paramètres théoriques et un seul jeu de paramètres conseillés,
//   une seule bannière de conformité ou de divergence.
// Les démonstrations complètes sont dans documentation/Loi_Eau.md.

// Trace DEBUG : équation de la loi d'eau évaluée pendant l'analyse
journaliser('Équation de la loi d\'eau évaluée : ' . $Equation_loi_eau, 'DEBUG');

// Nuage du besoin : tous les relevés de la période, [température extérieure, température de départ]
$Donnees_LoiEau_php = array();

foreach($Lignes_LoiEau as $ligne_LoiEau):

      $Donnees_LoiEau_php[] = array($ligne_LoiEau[1], $ligne_LoiEau[2]);

endforeach;

// Droite du besoin de la maison sur l'ensemble du nuage :
// température de départ mesurée = f(température extérieure)
$Regression_besoin = Regression_lineaire($Donnees_LoiEau_php);

// Consigne d'ambiance de l'analyse (pivot de la loi d'eau) : la consigne ACTUELLE
// de la PAC dès qu'elle est connue (derniers réglages valides en base),
// sinon celle du réglage le plus récent de la période
$Consigne_analyse = null;

if ($Reglages_actuels_loi_eau !== null):
      $Consigne_analyse = $Reglages_actuels_loi_eau['consigne'];
elseif (count($Lignes_LoiEau) > 0):
      $Consigne_analyse = $Lignes_LoiEau[count($Lignes_LoiEau) - 1][5];
endif;

// ------------------- AJUSTEMENT MINIMAX : COEFFICIENTS CONSEILLÉS -------------------

// La courbe de chauffage du régulateur est ajustée sur la droite du besoin
// en minimisant l'écart maximal entre les deux courbes (approximation de
// minimax numérique, indépendante de la forme de l'équation) sur la plage
// d'ajustement fixe, de
// $T_ext_ajustement_mini °C à $T_ext_ajustement_maxi °C : les coefficients
// exacts donnent la courbe la plus proche possible de la droite, dans un
// bandeau de ± écart maximal, puis sont arrondis aux pas de réglage de la
// PAC (0,02 / 0,5 °C) pour former les
// coefficients conseillés réglables dans le menu installateur. Le résultat
// est insensible à l'influence d'ambiance (ligne 750), à l'adaptation de
// courbe et aux écrêtages (lignes 740 / 741).
$Pente_exacte = null;
$Translation_exacte = null;
$Ecart_maxi = null;
$Pente_conseillee = null;
$Translation_conseillee = null;

$Ajustement_theorique = null;

if ($Regression_besoin !== null && $Consigne_analyse !== null):

      $Ajustement_theorique = Coefficients_theoriques($Regression_besoin, $Consigne_analyse, $T_ext_ajustement_mini, $T_ext_ajustement_maxi);

endif;

if ($Ajustement_theorique !== null):

      $Pente_exacte = $Ajustement_theorique['pente'];                      // Coefficients exacts du calcul (courbe théorique)
      $Translation_exacte = $Ajustement_theorique['translation'];
      $Ecart_maxi = $Ajustement_theorique['ecart_max'];                    // Écart maximal entre la courbe théorique et la droite du besoin

      $Pente_conseillee = round($Pente_exacte / $Pente_pas) * $Pente_pas;            // Arrondi à l'incrément de réglage
      $Pente_conseillee = max($Pente_mini, min($Pente_maxi, $Pente_conseillee));                    // Bornage à la plage de réglage
      $Translation_conseillee = round($Translation_exacte / $Translation_pas) * $Translation_pas;
      $Translation_conseillee = max($Translation_mini, min($Translation_maxi, $Translation_conseillee));

endif;

// ------------------- CONFORMITÉ DES RÉGLAGES ACTUELS -------------------

// Comparaison des paramètres ACTUELS de la PAC (derniers réglages en base,
// Pente et Translation) aux coefficients conseillés : conformes s'ils sont
// égaux (à l'epsilon près, bruits d'arrondi du calcul et de la conversion des
// DECIMAL de la base), divergents sinon. Le graphe masque la courbe verte et
// les réglages conseillés quand ils sont conformes — une seule bannière,
// commune à toute la période
$Recommandation_conforme = (     $Pente_conseillee !== null
                              && $Reglages_actuels_loi_eau !== null
                              && abs($Reglages_actuels_loi_eau['pente'] - $Pente_conseillee) < 0.001
                              && abs($Reglages_actuels_loi_eau['translation'] - $Translation_conseillee) < 0.001 );

// ------------------- COURBES THÉORIQUE ET RECOMMANDÉE UNIQUES -------------------

// Courbe théorique (coefficients exacts du calcul) et courbe recommandée
// (coefficients conseillés), tracées de la borne gauche à la borne droite du
// graphique pour occuper toute la largeur disponible — une seule de chaque,
// quelle que soit la quantité de réglages détectés
$Courbe_theorique_php = array();
$Courbe_recommandee_php = array();

if (count($Donnees_LoiEau_php) > 0 && $Consigne_analyse !== null):

      for ($i = 0; $i < $Points_courbe_theorique; $i++):
            $T_ext = $T_ext_graphe_mini + ($T_ext_graphe_maxi - $T_ext_graphe_mini) * $i / ($Points_courbe_theorique - 1);
            if ($Pente_exacte !== null):
                  $Courbe_theorique_php[] = array($T_ext, Temperature_depart_loi_eau($T_ext, $Consigne_analyse, $Pente_exacte, $Translation_exacte));
            endif;
            if ($Pente_conseillee !== null):
                  $Courbe_recommandee_php[] = array($T_ext, Temperature_depart_loi_eau($T_ext, $Consigne_analyse, $Pente_conseillee, $Translation_conseillee));
            endif;
      endfor;

endif;

// Droite du besoin prolongée d'un bord à l'autre du graphique : deux points
// suffisent, calculés aux bornes gauche et droite
$Droite_besoin_php = array();

if ($Regression_besoin !== null):
      $Droite_besoin_php[] = array($T_ext_graphe_mini, $Regression_besoin['pente'] * $T_ext_graphe_mini + $Regression_besoin['ordonnee']);
      $Droite_besoin_php[] = array($T_ext_graphe_maxi, $Regression_besoin['pente'] * $T_ext_graphe_maxi + $Regression_besoin['ordonnee']);
endif;

// Courbe de la loi d'eau réglée dans la PAC : UNIQUE, calculée
// depuis les réglages ACTUELS (Pente / Translation / consigne des derniers
// réglages valides en base) — aucune recherche de réglages n'est
// menée sur la période demandée ; la courbe n'existe que si des réglages
// actuels valides sont disponibles
$Courbe_reglee_php = array();

if ($Reglages_actuels_loi_eau !== null):

      for ($i = 0; $i < $Points_courbe_theorique; $i++):
            $T_ext = $T_ext_graphe_mini + ($T_ext_graphe_maxi - $T_ext_graphe_mini) * $i / ($Points_courbe_theorique - 1);
            $Courbe_reglee_php[] = array($T_ext, Temperature_depart_loi_eau($T_ext, $Reglages_actuels_loi_eau['consigne'], $Reglages_actuels_loi_eau['pente'], $Reglages_actuels_loi_eau['translation']));
      endfor;

endif;

// Formatage des tableaux uniques en JSON pour le graphique
$Donnees_LoiEau_json = json_encode($Donnees_LoiEau_php);
$Droite_besoin_json = json_encode($Droite_besoin_php);
$Courbe_theorique_json = json_encode($Courbe_theorique_php);
$Courbe_recommandee_json = json_encode($Courbe_recommandee_php);
$Courbe_reglee_json = json_encode($Courbe_reglee_php);

// Analyse globale unique transmise au graphique : nuage, droite du
// besoin, coefficients exacts et conseillés, consigne d'ambiance de l'analyse
// et courbe réglée (réglages ACTUELS de la PAC)
$Analyse_loi_eau = array(  'consigne'                  => $Consigne_analyse,
                           'reg_besoin'                => $Regression_besoin,
                           'pente_exacte'              => $Pente_exacte,                // Coefficients exacts du calcul (courbe théorique)
                           'translation_exacte'        => $Translation_exacte,
                           'ecart_max'                 => $Ecart_maxi,                   // Écart maximal entre la courbe théorique et la droite du besoin
                           'pente_conseillee'          => $Pente_conseillee,             // Coefficients arrondis aux pas de réglage : recommandation principale
                           'translation_conseillee'    => $Translation_conseillee,
                           'conforme_recommandation'   => $Recommandation_conforme,      // Réglages actuels de la PAC identiques aux coefficients conseillés (issue #79)
                           'pente_reglee'              => ($Reglages_actuels_loi_eau !== null ? $Reglages_actuels_loi_eau['pente'] : null),           // Réglages ACTUELS de la PAC (courbe réglée, issue #83)
                           'translation_reglee'        => ($Reglages_actuels_loi_eau !== null ? $Reglages_actuels_loi_eau['translation'] : null),
                           'besoin_json'               => $Donnees_LoiEau_json,
                           'droite_besoin_json'        => $Droite_besoin_json,
                           'courbe_theorique_json'     => $Courbe_theorique_json,
                           'courbe_recommandee_json'   => $Courbe_recommandee_json,
                           'courbe_reglee_json'        => $Courbe_reglee_json );

// Trace DEBUG : détail de l'analyse GLOBALE — droite du besoin unique,
// coefficients exacts du minimax avec l'écart maximal, coefficients conseillés et
// conformité des réglages actuels (une seule analyse par période)
$detail_analyse = 'Analyse loi d\'eau (globale, ' . count($Donnees_LoiEau_php) . ' relevé(s))';

if ($Regression_besoin !== null):
      $detail_analyse .= ' — droite du besoin : T° départ = '
          . round($Regression_besoin['pente'], 3) . ' × T° ext + '
          . round($Regression_besoin['ordonnee'], 2) . ' (R² '
          . round($Regression_besoin['r2'], 4) . ')';
else:
      $detail_analyse .= ' — droite du besoin : impossible (points insuffisants ou abscisses identiques)';
endif;

if ($Ajustement_theorique !== null):
      $detail_analyse .= ' — coefficients exacts : Pente ' . $Pente_exacte
          . ', Translation ' . $Translation_exacte . ' °C (écart maximal '
          . round($Ecart_maxi, 3) . ' °C)';
else:
      $detail_analyse .= ' — coefficients exacts : impossible (droite croissante ou neutralité hors plage)';
endif;

if ($Pente_conseillee !== null):
      $detail_analyse .= ' — coefficients conseillés : Pente ' . $Pente_conseillee
          . ', Translation ' . $Translation_conseillee . ' °C';
      $detail_analyse .= ($Recommandation_conforme
          ? ' — réglages actuels de la PAC CONFORMES à la recommandation'
          : ' — réglages actuels de la PAC DIVERGENTS de la recommandation');
else:
      $detail_analyse .= ' — coefficients conseillés : aucun';
endif;

journaliser($detail_analyse, 'DEBUG');

// Trace DEBUG : détail de l'analyse GLOBALE — droite du besoin unique,
// coefficients exacts du minimax avec l'écart maximal, coefficients conseillés et
// conformité des réglages actuels (une seule analyse par période)
$detail_analyse = 'Analyse loi d\'eau (globale, ' . count($Donnees_LoiEau_php) . ' relevé(s))';

if ($Regression_besoin !== null):
      $detail_analyse .= ' — droite du besoin : T° départ = '
          . round($Regression_besoin['pente'], 3) . ' × T° ext + '
          . round($Regression_besoin['ordonnee'], 2) . ' (R² '
          . round($Regression_besoin['r2'], 4) . ')';
else:
      $detail_analyse .= ' — droite du besoin : impossible (points insuffisants ou abscisses identiques)';
endif;

if ($Ajustement_theorique !== null):
      $detail_analyse .= ' — coefficients exacts : Pente ' . $Pente_exacte
          . ', Translation ' . $Translation_exacte . ' °C (écart maximal '
          . round($Ecart_maxi, 3) . ' °C)';
else:
      $detail_analyse .= ' — coefficients exacts : impossible (droite croissante ou neutralité hors plage)';
endif;

if ($Pente_conseillee !== null):
      $detail_analyse .= ' — coefficients conseillés : Pente ' . $Pente_conseillee
          . ', Translation ' . $Translation_conseillee . ' °C';
      $detail_analyse .= ($Recommandation_conforme
          ? ' — réglages actuels de la PAC CONFORMES à la recommandation'
          : ' — réglages actuels de la PAC DIVERGENTS de la recommandation');
else:
      $detail_analyse .= ' — coefficients conseillés : aucun';
endif;

journaliser($detail_analyse, 'DEBUG');

// ============================ FINALISATION ============================

// Libération du résultat avant la fermeture (le statement est déjà fermé
// par executerRequetePreparee)
mysqli_free_result($resultat);
fermerConnexionMySQL($dbb);

?>
