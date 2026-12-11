<?php

/**
 * =====================================================================
 *  Recettes_Loi_Eau.php - Recettes de filtres du graphe loi d'eau
 *
 *  Ce fichier ne concerne QUE la fonctionnalité loi d'eau,
 *  il vit donc dans son répertoire dédié (Graphe_loi_eau/) et non dans
 *  Utils/ — seules les fonctions partagées entre fonctionnalités y
 *  restent.
 *
 *  Les filtres du nuage de points du graphe loi d'eau sont paramétrables,
 *  composés librement par l'utilisateur sur la page dédiée (Filtres_Loi_Eau.php)
 *  et réutilisables via des recettes. Aucune recette « standard » enregistrée
 *  n'existe : les valeurs par défaut sont DÉFINIES
 *  DANS LE CODE (recetteStandardDefaut()) et servent de REPLI quand aucune
 *  recette n'existe dans le répertoire ou que le répertoire n'existe pas.
 *
 *  Principe des recettes :
 *  - un répertoire de recettes : sous-répertoire IMPOSÉ Recettes du stockage
 *    des données (paramètre REPERTOIRE_DONNEES, IMPÉRATIF :
 *    aucun répertoire implicite n'est jamais créé,
 *    cf. recettesConfigurees()) contient un fichier JSON par recette + un
 *    index.json (liste des identifiants et noms) ;
 *  - le nom de FICHIER d'une recette n'est JAMAIS dérivé d'une saisie :
 *    un identifiant hexadécimal aléatoire est généré côté serveur, le nom
 *    libre de l'utilisateur n'est qu'une donnée du contenu ;
 *  - recette_active.json : pointeur vers l'identifiant de la recette
 *    ENREGISTRÉE active, écrit par la page dédiée et lu par le graphe — aucun
 *    filtre ne transite dans les formulaires (seule la période reste saisie
 *    sur la page index) ; sans pointeur valide (répertoire absent ou vide),
 *    le repli est la recette du code, jamais écrite sur le disque ;
 *  - les écritures se font avec LOCK_EX (comme le journal) et les lectures
 *    sont validées : une entrée invalide est ignorée avec un avertissement
 *    journalisé.
 *
 *  Fonctions disponibles :
 *  - definirFiltresLoiEau()      : Description centralisée des 11 filtres
 *                                  (clé, colonne MySQL, type, libellé)
 *  - definirJoursSemaineLoiEau() : Jours de la semaine proposés au filtre
 *                                  dédié, numérotés comme la
 *                                  colonne date (1 = lundi ... 7 = dimanche)
 *  - recettesConfigurees()       : recettes utilisables ? (paramétrage requis,
 *                                  aucun répertoire implicite jamais créé)
 *  - recetteStandardDefaut()     : Recette DE REPLI du code (jamais
 *                                  enregistrée sur disque)
 *  - lireIndexRecettes()         : Liste des recettes enregistrées (id -> nom)
 *  - lireRecette()               : Lecture VALIDÉE d'une recette enregistrée
 *  - enregistrerRecette()        : Écriture d'une recette (LOCK_EX)
 *  - majEntreeIndexRecettes()    : Enregistre/retire une entrée de l'index
 *  - supprimerRecette()          : Suppression d'une recette enregistrée
 *  - lireRecetteActive()         : Recette active (repli : recette du code)
 *  - definirRecetteActive()      : Écrit le pointeur recette_active.json
 *  - construireConditionsLoiEau(): Conditions SQL préparées des filtres actifs
 *                                  (liste blanche des colonnes filtrables)
 *  - resumerFiltresActifs()      : Résumé lisible des filtres actifs d'une
 *                                  recette (rappel sur index et graphe)
 * =====================================================================
 */

// Journalisation : avertissement pour chaque recette invalide ignorée
// Chargeur de configuration : répertoire des recettes lu via valeurConfiguration()
// Lecture/écriture JSON et identifiants de fichier : fonctions partagées
include_once __DIR__ . '/../Utils/ConfigurationUtils.php';
include_once __DIR__ . '/../Utils/JournalUtils.php';
// Opérations fichiers partagées : création du répertoire des recettes
include_once __DIR__ . '/../Utils/FichiersUtils.php';
include_once __DIR__ . '/../Utils/JsonUtils.php';

// Répertoire des recettes : sous-répertoire IMPOSÉ Recettes du stockage des données (paramètre REPERTOIRE_DONNEES)

/**
 * Description centralisée des 11 filtres du nuage de points du graphe loi
 * d'eau. C'est la LISTE BLANCHE des filtres acceptés : aucune
 * autre clé ne peut figurer dans une recette, et chaque clé (jamais une
 * saisie) est associée à sa colonne MySQL — aucune interpolation de
 * chaîne n'a lieu dans les requêtes (requêtes préparées).
 *
 * Types de filtres :
 *  - 'bornes'  : valeurs numériques mini / maxi (mini ou maxi null = pas de
 *                borne de ce côté)
 *  - 'liste'   : liste de valeurs réelles de la BD, en mode 'inclus'
 *                (seulement celles cochées) ou 'exclus' (toutes sauf celles
 *                cochées)
 *  - 'horaire' : créneau horaire (heures début / fin, incluses)
 *  - 'jours'   : jours de la semaine, en mode 'inclus' ou
 *                'exclus' — numérotation 1 = lundi ... 7 = dimanche,
 *                cohérente avec WEEKDAY() de MySQL + 1
 */
function definirFiltresLoiEau(): array
{
    global $champ01, $champ12, $champ13, $champ14, $champ15, $champ17, $champ18, $champ20, $champ21, $champ23, $champ24;

    return array(
        'creneau_horaire'            => array('colonne' => $champ01, 'type' => 'horaire', 'libelle' => 'Créneau horaire'),
        // Jours de la semaine : relevés du jour inclus ou exclus, sur la colonne de date
        'jours_semaine'               => array('colonne' => $champ01, 'type' => 'jours',  'libelle' => 'Jours de la semaine'),
        'Temperature_exterieure'      => array('colonne' => $champ12, 'type' => 'bornes',  'libelle' => 'Température extérieure', 'unite' => '°C'),
        'Temperature_ambiante_reelle'=> array('colonne' => $champ13, 'type' => 'bornes',  'libelle' => 'Température ambiante réelle', 'unite' => '°C'),
        'Temperature_depart'          => array('colonne' => $champ14, 'type' => 'bornes',  'libelle' => 'Température de départ', 'unite' => '°C'),
        'Temperature_retour'          => array('colonne' => $champ15, 'type' => 'bornes',  'libelle' => 'Température de retour', 'unite' => '°C'),
        // Unité % (et non °C) : plage 0...100 % du paramètre 8413 de la notice Alfea (alfea_extensa_parametres.json)
        'Modulation'                  => array('colonne' => $champ17, 'type' => 'bornes',  'libelle' => 'Modulation du compresseur', 'unite' => '%'),
        'Etat_resistance_1'           => array('colonne' => $champ20, 'type' => 'liste',   'libelle' => 'État résistance 1'),
        'Etat_resistance_2'           => array('colonne' => $champ21, 'type' => 'liste',   'libelle' => 'État résistance 2'),
        'Etat_PAC'                    => array('colonne' => $champ23, 'type' => 'liste',   'libelle' => 'État de la PAC'),
        'Etat_ECS'                    => array('colonne' => $champ24, 'type' => 'liste',   'libelle' => 'État de l\'ECS'),
    );
}

/**
 * Jours de la semaine proposés par le filtre dédié, numérotés
 * comme la colonne de date est lue par la requête (WEEKDAY() + 1) : 1 =
 * lundi, 7 = dimanche. Fonction partagée entre la page des filtres (cases à
 * cocher), la validation des recettes et le résumé des filtres actifs — un
 * seul endroit pour ajouter ou renommer un jour.
 *
 * @return array Tableau numéro de jour (1 à 7) => libellé affiché
 */
function definirJoursSemaineLoiEau(): array
{
    return array(
        1 => 'Lundi',
        2 => 'Mardi',
        3 => 'Mercredi',
        4 => 'Jeudi',
        5 => 'Vendredi',
        6 => 'Samedi',
        7 => 'Dimanche',
    );
}

/**
 * Recette DE REPLI définie DANS LE CODE : créneau 0 h → 6 h,
 * compresseur 1 allumé, ECS sans « Charge active » ni « Charge résistance
 * électrique », température ambiante réelle fixée à 21,5 °C et température de
 * départ plafonnée à 40 °C. Les autres filtres sont désactivés.
 * Ce n'est PAS une recette enregistrable : elle n'apparaît ni dans l'index ni
 * dans le menu déroulant de la page dédiée, et AUCUN fichier ne l'écrit jamais
 * sur le disque. Elle est utilisée comme solution de repli quand aucune
 * recette n'existe (répertoire absent ou vide, recette active introuvable).
 * La période (dates de début et de fin) reste saisie sur la page de paramétrage.
 */
function recetteStandardDefaut(): array
{
    return array(
        'nom'     => 'Standard (par défaut du code)',
        'filtres' => array(
            'creneau_horaire'             => array('actif' => true, 'heure_debut' => 0, 'heure_fin' => 6),
            'jours_semaine'               => array('actif' => false, 'mode' => 'exclus', 'valeurs' => array()),
            'Temperature_exterieure'      => array('actif' => false),
            'Temperature_ambiante_reelle' => array('actif' => true, 'mini' => 21.5, 'maxi' => 21.5),
            'Temperature_depart'          => array('actif' => true, 'mini' => null, 'maxi' => 40),
            'Temperature_retour'           => array('actif' => false),
            'Modulation'                  => array('actif' => false),
            'Etat_resistance_1'           => array('actif' => false),
            'Etat_resistance_2'           => array('actif' => false),
            'Etat_PAC'                    => array('actif' => true, 'mode' => 'inclus', 'valeurs' => array('Compresseur 1 allumé')),
            'Etat_ECS'                    => array('actif' => true, 'mode' => 'exclus', 'valeurs' => array('Charge active', 'Charge résistance électrique')),
        ),
    );
}

/**
 * Valeurs proposées EN DUR pour les filtres de type liste :
 * la page dédiée n'interroge PAS la base de données à chaque
 * chargement pour lister les valeurs possibles ni compter leurs occurrences —
 * la page reste instantanée même sur une grosse table. Les valeurs ci-dessous
 * sont les états réellement présents dans la base de l'installation (relevés
 * par l'utilisateur sur ses données) : chaque clé de filtre de type liste de
 * definirFiltresLoiEau() y trouve valeur SQL => libellé affiché. Pour ajouter
 * ou retirer une valeur, mapper ICI, à ce seul endroit. La valeur vide
 * ('', relevés sans état) est proposée sous le libellé « (sans valeur) ».
 */
function definirValeursListeesLoiEau(): array
{
    return array(
        'Etat_PAC'          => array(
            ''                                     => '(sans valeur)',
            '---'                                  => '---',
            'Compresseur 1 allumé'                 => 'Compresseur 1 allumé',
            'Compresseur et résist. électr.enclenchés' => 'Compresseur et résistances électriques enclenchés',
            'Défaut'                               => 'Défaut',
            'Dégivrage actif'                      => 'Dégivrage actif',
            'Départ actif'                        => 'Départ actif',
            'Durée d\'arrêt compresseur min actif'  => 'Durée d\'arrêt compresseur min. actif',
            'Fonctionnement de secours'           => 'Fonctionnement de secours',
            'Libéré, compresseur prêt'            => 'Libéré, compresseur prêt',
            'Pas de demande de chaleur'            => 'Pas de demande de chaleur',
            'Pas de réponse'                       => 'Pas de réponse',
            'Protection hors-gel de l\'installation active' => 'Protection hors-gel de l\'installation active',
            'Retard à l\'arrêt activ'              => 'Retard à l\'arrêt activé',
            'Temps de marche compresseur min. actif'     => 'Temps de marche compresseur min. actif',
        ),
        'Etat_ECS'          => array(
            ''                                     => '(sans valeur)',
            '---'                                  => '---',
            'Arrêt'                                => 'Arrêt',
            'Blocage de charge actif'              => 'Blocage de charge actif',
            'Chargé'                              => 'Chargé',
            'Charge active'                       => 'Charge active',
            'Charge résistance électrique'        => 'Charge résistance électrique',
            'Pas de réponse'                       => 'Pas de réponse',
            'Retard à l\'arrêt activ'              => 'Retard à l\'arrêt activé',
        ),
        'Etat_resistance_1' => array(
            '0'                                    => 'Arrêt (0)',
            '50'                                   => 'Marche (50)',
        ),
        'Etat_resistance_2' => array(
            '0'                                    => 'Arrêt (0)',
            '50'                                   => 'Marche (50)',
        ),
    );
}

/**
 * Recettes configurées ? NON si le stockage des données (paramètre
 * REPERTOIRE_DONNEES) n'est pas renseigné dans la configuration :
 * dans ce cas AUCUN fichier ni répertoire n'est créé,
 * modifié ou lu — la sauvegarde, la modification, la duplication, la
 * suppression et l'activation de recettes sont refusées (message bloquant sur
 * la page dédiée, échec journalisé), et le graphe loi d'eau fonctionne avec
 * les filtres par défaut DÉFINIS DANS LE CODE (recetteStandardDefaut(),
 * jamais écrits sur le disque). Le paramétrage est donc OBLIGATOIRE pour
 * utiliser des recettes enregistrées.
 */
function recettesConfigurees(): bool
{
    // Le répertoire des recettes est un sous-répertoire imposé du stockage des
    // données : il suffit que la racine (REPERTOIRE_DONNEES) soit renseignée
    return repertoireDonnees('Recettes') !== '';
}

/**
 * Répertoire des recettes : sous-répertoire imposé Recettes du stockage des
 * données, normalisé (séparateur final) — '' si le paramètre
 * n'est pas renseigné (recettes désactivées, cf. recettesConfigurees()).
 */
function repertoireRecettesLoiEau(): string
{
    // Sous-répertoire imposé Recettes du stockage des données : le chemin
    // est construit par la fonction universelle cheminFichierStockage()
    // (StockageUtils.php)
    if (!recettesConfigurees()):
        return '';
    endif;

    return cheminFichierStockage('Recettes');
}

/**
 * Chemin du fichier d'une recette. L'identifiant est VALIDÉ ici : pattern
 * [A-Za-z0-9_]{1,64} uniquement, sinon null — aucun appel ne peut faire
 * sortir la lecture du répertoire des recettes (le nom de fichier n'est
 * jamais dérivé d'une saisie). Retourne null si le
 * répertoire des recettes n'est pas configuré : aucun fichier ne peut être
 * lu ni écrit.
 */
function cheminFichierRecette(string $id): ?string
{
    if (!recettesConfigurees()):
        return null;
    endif;

    if (!validerIdentifiantFichier($id)):
        return null;
    endif;

    // Chemin construit par la fonction universelle cheminFichierStockage()
    // (StockageUtils.php)
    return cheminFichierStockage('Recettes', $id . '.json');
}

/**
 * Lit l'index des recettes ENREGISTRÉES (index.json) et renvoie la liste sous
 * la forme id -> nom. La recette de repli du code n'y figure jamais : ce ne
 * sont pas des recettes enregistrées. Une entrée d'index pointant vers un
 * fichier absent ou invalide est ignorée avec un avertissement journalisé
 * (lecture validée).
 * Si l'index est absent ou vide (ou le répertoire non configuré), la liste
 * est vide : le graphe utilise alors la recette de repli du code.
 */
function lireIndexRecettes(): array
{
    $recettes = array();

    // Répertoire non configuré : aucune recette enregistrée
    if (!recettesConfigurees()):
        return $recettes;
    endif;

    $chemin_index = repertoireRecettesLoiEau() . 'index.json';

    if (!is_file($chemin_index)):
        return $recettes;
    endif;

    $donnees = lireFichierJson($chemin_index);
    if ($donnees === null):
        journaliser('Recettes loi d\'eau : index.json illisible, aucune recette proposée', 'ERREUR');
        return $recettes;
    endif;

    foreach ($donnees as $entree):

        if (!is_array($entree) || !isset($entree['id']) || !isset($entree['nom'])):
            journaliser('Recettes loi d\'eau : entrée d\'index invalide ignorée', 'ERREUR');
            continue;
        endif;

        if (cheminFichierRecette($entree['id']) === null):
            continue;
        endif;

        $recettes[$entree['id']] = (string) $entree['nom'];

    endforeach;

    return $recettes;
}

/**
 * Valide le contenu d'une recette (lecture validée) :
 * seuls les filtres de la liste blanche définirFiltresLoiEau() sont
 * acceptés, avec des valeurs plausibles (heures 0-23, valeurs de bornes ou
 * listes cohérentes). Toute anomalie : le filtre concerné est désactivé
 * (avertissement journalisé), la recette reste utilisable.
 */
function validerRecette(array $recette, string $id): array
{
    $filtres_definis = definirFiltresLoiEau();
    $standard = recetteStandardDefaut();

    $recette_validee = array(
        'id'      => $id,
        'nom'     => (isset($recette['nom']) && is_string($recette['nom'])) ? trim(mb_substr($recette['nom'], 0, 60)) : 'Sans nom',
        'filtres' => array(),
    );

    foreach ($filtres_definis as $cle_filtre => $definition):

        // Filtre absent de la recette : désactivé
        if (!isset($recette['filtres'][$cle_filtre]) || !is_array($recette['filtres'][$cle_filtre])):
            $recette_validee['filtres'][$cle_filtre] = $standard['filtres'][$cle_filtre];
            $recette_validee['filtres'][$cle_filtre]['actif'] = false;
            continue;
        endif;

        $filtre = $recette['filtres'][$cle_filtre];
        $filtre_valide = array('actif' => !empty($filtre['actif']));

        switch ($definition['type']):

            case 'horaire':
                $filtre_valide['heure_debut'] = (isset($filtre['heure_debut']) && $filtre['heure_debut'] >= 0 && $filtre['heure_debut'] <= 23) ? (int) $filtre['heure_debut'] : 0;
                $filtre_valide['heure_fin'] = (isset($filtre['heure_fin']) && $filtre['heure_fin'] >= 0 && $filtre['heure_fin'] <= 23) ? (int) $filtre['heure_fin'] : 6;
                if ($filtre_valide['heure_debut'] > $filtre_valide['heure_fin']):
                    journaliser('Recette loi d\'eau « ' . $recette_validee['nom'] . ' » : créneau horaire invalide (' . $filtre_valide['heure_debut'] . ' h - ' . $filtre_valide['heure_fin'] . ' h), filtre désactivé', 'ERREUR');
                    $filtre_valide['actif'] = false;
                endif;
                break;

            case 'bornes':
                $filtre_valide['mini'] = (isset($filtre['mini']) && is_numeric($filtre['mini'])) ? (float) $filtre['mini'] : null;
                $filtre_valide['maxi'] = (isset($filtre['maxi']) && is_numeric($filtre['maxi'])) ? (float) $filtre['maxi'] : null;
                if ($filtre_valide['mini'] !== null && $filtre_valide['maxi'] !== null && $filtre_valide['mini'] > $filtre_valide['maxi']):
                    journaliser('Recette loi d\'eau « ' . $recette_validee['nom'] . ' » : bornes inversées sur ' . $definition['libelle'] . ', filtre désactivé', 'ERREUR');
                    $filtre_valide['actif'] = false;
                endif;
                break;

            case 'liste':
                $filtre_valide['mode'] = (isset($filtre['mode']) && in_array($filtre['mode'], array('inclus', 'exclus'), true)) ? $filtre['mode'] : 'exclus';
                $filtre_valide['valeurs'] = array();
                // Valeurs acceptées : uniquement celles déclarées EN DUR pour ce
                // filtre (definirValeursListeesLoiEau()) — la valeur vide '' y
                // figure pour certains filtres (« (sans valeur) » : relevés sans état).
                // Les clés NUMÉRIQUES du tableau PHP (états des
                // résistances « 0 » / « 50 ») sont converties en ENTIERS par PHP,
                // alors que le formulaire envoie des CHAÎNES — les clés sont donc
                // normalisées en chaînes pour que la comparaison stricte réussisse
                $valeurs_declarees = array_map('strval', array_keys(definirValeursListeesLoiEau()[$cle_filtre] ?? array()));
                if (isset($filtre['valeurs']) && is_array($filtre['valeurs'])):
                    foreach ($filtre['valeurs'] as $valeur):
                        if (is_string($valeur) && in_array($valeur, $valeurs_declarees, true)):
                            $filtre_valide['valeurs'][] = $valeur;
                        endif;
                    endforeach;
                endif;
                if (empty($filtre_valide['valeurs'])):
                    journaliser('Recette loi d\'eau « ' . $recette_validee['nom'] . ' » : liste vide sur ' . $definition['libelle'] . ', filtre désactivé', 'ERREUR');
                    $filtre_valide['actif'] = false;
                endif;
                break;

            case 'jours':
                // Jours de la semaine : mode inclus / exclus et jours
                // validés uniquement parmi ceux proposés (1 à 7)
                $filtre_valide['mode'] = (isset($filtre['mode']) && in_array($filtre['mode'], array('inclus', 'exclus'), true)) ? $filtre['mode'] : 'exclus';
                $filtre_valide['valeurs'] = array();
                if (isset($filtre['valeurs']) && is_array($filtre['valeurs'])):
                    foreach ($filtre['valeurs'] as $numero_jour):
                        $numero_jour = (int) $numero_jour;
                        if ($numero_jour >= 1 && $numero_jour <= 7 && !in_array($numero_jour, $filtre_valide['valeurs'], true)):
                            $filtre_valide['valeurs'][] = $numero_jour;
                        endif;
                    endforeach;
                endif;
                if (empty($filtre_valide['valeurs'])):
                    journaliser('Recette loi d\'eau « ' . $recette_validee['nom'] . ' » : aucun jour coché sur ' . $definition['libelle'] . ', filtre désactivé', 'ERREUR');
                    $filtre_valide['actif'] = false;
                endif;
                break;

        endswitch;

        $recette_validee['filtres'][$cle_filtre] = $filtre_valide;

    endforeach;

    return $recette_validee;
}

/**
 * Lit une recette ENREGISTRÉE VALIDÉE depuis son fichier JSON. Retourne null
 * si la recette est introuvable ou invalide (répertoire non configuré,
 * identifiant invalide, fichier absent, JSON illisible) — l'appelant
 * décide alors de la solution de repli (recette du code). La recette de
 * repli du code n'est PAS relue ici : elle n'existe pas sur le disque.
 */
function lireRecette(string $id): ?array
{
    $chemin = cheminFichierRecette($id);
    if ($chemin === null || !is_file($chemin)):
        journaliser('Recette loi d\'eau introuvable : ' . $id, 'ERREUR');
        return null;
    endif;

    $donnees = lireFichierJson($chemin);
    if ($donnees === null):
        journaliser('Recette loi d\'eau illisible (JSON invalide) : ' . $id, 'ERREUR');
        return null;
    endif;

    return validerRecette($donnees, $id);
}

/**
 * Écrit une recette dans son fichier JSON (écriture atomique avec LOCK_EX,
 * comme le journal) et met à jour l'index.json si
 * demandé. Retourne true en cas de succès, false sinon (échec journalisé).
 */
function enregistrerRecette(string $id, array $recette, bool $maj_index = true): bool
{
    $chemin = cheminFichierRecette($id);
    if ($chemin === null):
        journaliser('Enregistrement de recette loi d\'eau refusé : identifiant invalide', 'ERREUR');
        return false;
    endif;

    $repertoire = repertoireRecettesLoiEau();
    if (!creerRepertoireSiAbsent($repertoire)):
        journaliser('Enregistrement de recette loi d\'eau impossible : répertoire des recettes inexistant (' . $repertoire . ')', 'ERREUR');
        return false;
    endif;

    // Contenu validé : la recette est passée par validerRecette avant d'arriver ici
    // (écriture JSON partagée avec LOCK_EX, cf. JsonUtils.php)
    if (!ecrireFichierJson($chemin, array('nom' => $recette['nom'], 'filtres' => $recette['filtres']))):
        journaliser('Échec d\'écriture de la recette loi d\'eau : ' . $id, 'ERREUR');
        return false;
    endif;

    if ($maj_index):
        if (!majEntreeIndexRecettes($id, $recette['nom'])):
            return false;
        endif;
    endif;

    return true;
}

/**
 * Met à jour l'entrée d'une recette dans l'index (index.json) : enregistre le
 * nom de la recette, ou retire l'entrée si $nom vaut null. Le motif
 * « lire l'index → modifier → écrire » est écrit une seule fois ici, partagé par
 * l'enregistrement et la suppression des recettes. Retourne false en cas
 * d'échec (journalisé par ecrireIndexRecettes()).
 */
function majEntreeIndexRecettes(string $id, ?string $nom): bool
{
    $index = lireIndexRecettes();

    if ($nom === null):
        unset($index[$id]);
    else:
        $index[$id] = $nom;
    endif;

    return ecrireIndexRecettes($index);
}

/**
 * Écrit l'index des recettes (index.json, LOCK_EX). Retourne false en cas
 * d'échec (journalisé).
 */
function ecrireIndexRecettes(array $recettes): bool
{
    $entrees = array();
    foreach ($recettes as $id => $nom):
        $entrees[] = array('id' => $id, 'nom' => $nom);
    endforeach;

    $chemin_index = repertoireRecettesLoiEau() . 'index.json';
    if (!ecrireFichierJson($chemin_index, $entrees)):
        journaliser('Échec d\'écriture de l\'index des recettes loi d\'eau', 'ERREUR');
        return false;
    endif;

    return true;
}

/**
 * Supprime une recette enregistrée (son fichier et son entrée d'index).
 * Si la recette supprimée était active, le pointeur recette_active.json est
 * supprimé : la prochaine lecture retombera sur la recette de repli du code
 * (aucune recette enregistrée active). Retourne true en cas de succès.
 */
function supprimerRecette(string $id): bool
{
    // Répertoire non configuré : aucune suppression possible
    if (!recettesConfigurees()):
        journaliser('Suppression de recette loi d\'eau refusée : le répertoire de stockage des données (REPERTOIRE_DONNEES) n\'est pas renseigné dans la configuration', 'ERREUR');
        return false;
    endif;

    $chemin = cheminFichierRecette($id);
    if ($chemin === null):
        return false;
    endif;

    if (is_file($chemin) && !unlink($chemin)):
        journaliser('Échec de suppression du fichier de recette loi d\'eau : ' . $id, 'ERREUR');
        return false;
    endif;

    if (!majEntreeIndexRecettes($id, null)):
        return false;
    endif;

    // La recette active supprimée : le pointeur est effacé et la solution de
    // repli (recette du code) devient la recette en vigueur
    $active = lireRecetteActive();
    if ($active['id'] === $id && is_file(repertoireRecettesLoiEau() . 'recette_active.json')):
        unlink(repertoireRecettesLoiEau() . 'recette_active.json');
    endif;

    journaliser('Recette loi d\'eau supprimée : ' . $id);

    return true;
}

/**
 * Lit la recette ACTIVE (pointeur recette_active.json,
 * lu par le graphe et la page index). Retourne un tableau id + recette :
 * si aucun pointeur valide n'existe (répertoire non configuré ou vide,
 * index absent, recette introuvable), le repli est la recette définie DANS
 * LE CODE (identifiant '' dans le retour — ce n'est pas une recette
 * enregistrée, rien n'est écrit sur le disque). Une recette enregistrée
 * active est TOUJOURS validée par validerRecette().
 */
function lireRecetteActive(): array
{
    // Par défaut AUCUNE recette enregistrée n'est active : les filtres de
    // repli du code (identifiant '' dans le retour) s'appliquent
    $id_actif = '';
    $chemin_pointeur = repertoireRecettesLoiEau() . 'recette_active.json';

    // Répertoire non configuré : aucun pointeur à lire, repli du code
    if (!recettesConfigurees()):
        static $signale = false;
        if (!$signale):
            journaliser('Recettes loi d\'eau désactivées : le répertoire de stockage des données (REPERTOIRE_DONNEES) n\'est pas renseigné dans la configuration, repli sur les filtres par défaut du code (aucune sauvegarde possible)', 'ERREUR');
            $signale = true;
        endif;
        return array('id' => $id_actif, 'recette' => recetteStandardDefaut());
    endif;

    $pointeur = lireFichierJson($chemin_pointeur);
    if ($pointeur !== null):
        if (isset($pointeur['id']) && is_string($pointeur['id']) && cheminFichierRecette($pointeur['id']) !== null):
            $id_actif = $pointeur['id'];
        else:
            journaliser('Pointeur de recette active loi d\'eau invalide : repli sur les filtres par défaut du code', 'ERREUR');
        endif;
    endif;

    // Aucun pointeur valide : repli du code (répertoire vide ou sans recette)
    if ($id_actif === ''):
        return array('id' => $id_actif, 'recette' => recetteStandardDefaut());
    endif;

    $recette = lireRecette($id_actif);
    if ($recette === null):
        journaliser('Recette active loi d\'eau introuvable : repli sur les filtres par défaut du code', 'ERREUR');
        $id_actif = '';
        $recette = recetteStandardDefaut();
    endif;

    return array('id' => $id_actif, 'recette' => $recette);
}

/**
 * Écrit le pointeur de recette active (recette_active.json, LOCK_EX) —
 * appelé par la page dédiée uniquement. Retourne false
 * si la recette visée est introuvable ou si l'écriture échoue.
 */
function definirRecetteActive(string $id): bool
{
    // Répertoire non configuré : aucune activation possible (aucun fichier écrit)
    if (!recettesConfigurees()):
        journaliser('Activation de recette loi d\'eau refusée : le répertoire de stockage des données (REPERTOIRE_DONNEES) n\'est pas renseigné dans la configuration', 'ERREUR');
        return false;
    endif;

    // La recette visée doit exister (identifiant non vide, enregistrée au disque)
    if ($id === ''):
        return false;
    endif;

    $recette_visee = lireRecette($id);
    if ($recette_visee === null):
        return false;
    endif;

    $repertoire = repertoireRecettesLoiEau();
    if (!creerRepertoireSiAbsent($repertoire)):
        journaliser('Activation de recette loi d\'eau impossible : répertoire des recettes inexistant', 'ERREUR');
        return false;
    endif;

    $chemin_pointeur = $repertoire . 'recette_active.json';
    if (!ecrireFichierJson($chemin_pointeur, array('id' => $id))):
        journaliser('Échec d\'écriture du pointeur de recette active loi d\'eau', 'ERREUR');
        return false;
    endif;

    return true;
}

/**
 * Construit les conditions SQL (partie WHERE hors période) correspondant
 * aux filtres ACTIFS d'une recette, pour une REQUÊTE PRÉPARÉE :
 * chaque colonne vient de la liste blanche définirFiltresLoiEau()
 * (jamais d'une saisie), chaque valeur est un paramètre lié '?'. Retourne
 * un tableau sql (chaîne avec marqueurs) / types (chaîne mysqli) / valeurs
 * (tableau ordonné des valeurs à lier) / filtres_actifs (liste des libellés
 * pour le résumé du graphe).
 */
function construireConditionsLoiEau(array $filtres): array
{
    $definitions = definirFiltresLoiEau();
    $fragments = array();
    $types = '';
    $valeurs = array();

    foreach ($definitions as $cle_filtre => $definition):

        if (empty($filtres[$cle_filtre]['actif'])):
            continue;
        endif;

        $filtre = $filtres[$cle_filtre];
        $colonne = $definition['colonne'];

        switch ($definition['type']):

            case 'horaire':
                // Créneau horaire : les heures de début et de fin sont incluses
                $fragments[] = "HOUR($colonne) BETWEEN ? AND ?";
                $types .= 'ii';
                $valeurs[] = $filtre['heure_debut'];
                $valeurs[] = $filtre['heure_fin'];
                break;

            case 'bornes':
                // Bornes mini / maxi : chaque borne absente (null) est ignorée
                if ($filtre['mini'] !== null):
                    $fragments[] = "$colonne >= ?";
                    $types .= 'd';
                    $valeurs[] = $filtre['mini'];
                endif;
                if ($filtre['maxi'] !== null):
                    $fragments[] = "$colonne <= ?";
                    $types .= 'd';
                    $valeurs[] = $filtre['maxi'];
                endif;
                break;

            case 'liste':
                // Liste inclus / exclus : une valeur = un paramètre lié '?',
                // jamais d'interpolation de chaîne
                if (empty($filtre['valeurs'])):
                    break;
                endif;
                $marqueurs = implode(', ', array_fill(0, count($filtre['valeurs']), '?'));
                $operateur = ($filtre['mode'] === 'inclus') ? 'IN' : 'NOT IN';
                $fragments[] = "$colonne $operateur ($marqueurs)";
                $types .= str_repeat('s', count($filtre['valeurs']));
                foreach ($filtre['valeurs'] as $valeur):
                    $valeurs[] = $valeur;
                endforeach;
                break;

            case 'jours':
                // Jours de la semaine : WEEKDAY() numérote de 0 (lundi)
                // à 6 (dimanche) — le + 1 ramène à la numérotation 1 à 7 du filtre ;
                // chaque jour coché est un paramètre lié '?', jamais interpolé
                $marqueurs = implode(', ', array_fill(0, count($filtre['valeurs']), '?'));
                $operateur = ($filtre['mode'] === 'inclus') ? 'IN' : 'NOT IN';
                $fragments[] = "(WEEKDAY($colonne) + 1) $operateur ($marqueurs)";
                $types .= str_repeat('i', count($filtre['valeurs']));
                foreach ($filtre['valeurs'] as $numero_jour):
                    $valeurs[] = (int) $numero_jour;
                endforeach;
                break;

        endswitch;

    endforeach;

    return array(
        'sql'     => implode("\n                        AND ", $fragments),
        'types'   => $types,
        'valeurs' => $valeurs,
    );
}

/**
 * Résumé lisible des filtres ACTIFS d'une recette
 * (rappel des filtres sur la page index et sur le graphe). Retourne un
 * tableau libellé -> description, vide si aucun filtre actif.
 */
function resumerFiltresActifs(array $recette): array
{
    $definitions = definirFiltresLoiEau();
    $resume = array();

    foreach ($definitions as $cle_filtre => $definition):

        $filtre = $recette['filtres'][$cle_filtre];
        if (empty($filtre['actif'])):
            continue;
        endif;

        switch ($definition['type']):

            case 'horaire':
                $resume[$definition['libelle']] = $filtre['heure_debut'] . ' h → ' . $filtre['heure_fin'] . ' h';
                break;

            case 'bornes':
                // Unité du filtre (°C pour les températures, % pour la modulation)
                $unite = ($definition['unite'] ?? '');
                $description = '';
                if ($filtre['mini'] !== null):
                    $description = '≥ ' . str_replace('.', ',', (string) $filtre['mini']) . ($unite !== '' ? ' ' . $unite : '');
                endif;
                if ($filtre['maxi'] !== null):
                    $description = ($description !== '' ? $description . ' et ' : '') . '≤ ' . str_replace('.', ',', (string) $filtre['maxi']) . ($unite !== '' ? ' ' . $unite : '');
                endif;
                if ($description !== ''):
                    $resume[$definition['libelle']] = $description;
                endif;
                break;

            case 'liste':
                $resume[$definition['libelle']] = ($filtre['mode'] === 'inclus' ? 'inclus : ' : 'exclu : ') . implode(', ', $filtre['valeurs']);
                break;

            case 'jours':
                // Jours de la semaine : libellés des jours cochés
                $libelles_jours = definirJoursSemaineLoiEau();
                $noms_jours = array();
                foreach ($filtre['valeurs'] as $numero_jour):
                    $noms_jours[] = $libelles_jours[$numero_jour] ?? (string) $numero_jour;
                endforeach;
                $resume[$definition['libelle']] = ($filtre['mode'] === 'inclus' ? 'inclus : ' : 'exclu : ') . implode(', ', $noms_jours);
                break;

        endswitch;

    endforeach;

    return $resume;
}

?>
