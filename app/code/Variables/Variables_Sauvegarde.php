<?php

/**
 * =====================================================================
 *  Variables_Sauvegarde.php - Configuration des variables de la sauvegarde des paramètres
 *
 *  Ce fichier regroupe toutes les déclarations de variables et de constantes
 *  propres à la fonctionnalité "Sauvegarder les paramètres".
 *  Il suit la même convention que Variables_Graphes.php : le fichier
 *  Variables_Donnees.php n'est pas modifié par cette fonctionnalité.
 *
 *  Contient :
 *  - Accès au serveur Web OZW672 (timeouts, arbres à parcourir ; l'adresse IP
 *    et le répertoire de sortie vivent dans la configuration)
 *  - Chemins des fichiers (notice de référence, CSV de sortie, snapshots, verrou)
 *  - Réglages de la boucle de lecture (délai, nombre d'essais)
 *
 *  Deux cibles d'inventaire coexistent :
 *  - la PAC (carte de régulation RVS), enrichie par correspondance BSB-LAN
 *    et par la notice Atlantic ;
 *  - le serveur OZW672 lui-même (arbre de menus propre du webserver),
 *    exporté sans aucun appariement.
 *
 *  Les identifiants du compte OZW672 (secrets OZW672_UTILISATEUR et
 *  OZW672_MOTDEPASSE) et l'adresse IP du webserver sont lus via le chargeur
 *  de configuration.
 * =====================================================================
 */

// Chargeur de configuration : unique point d'accès aux paramètres
// et secrets (les fichiers JSON de configuration vivent dans private/)
include_once __DIR__ . '/../Utils/ConfigurationUtils.php';

// ============================ ACCÈS AU SERVEUR WEB OZW672 ============================

// Adresse IP du webserver (paramètre OZW672_IP) → lue via valeurConfiguration() par OzwApiUtils.php
$ozw672_timeout_connexion_s = 10;              // Timeout de connexion TCP en secondes
$ozw672_timeout_requete_s = 30;                // Timeout de réponse HTTP en secondes (séquentiel strict : on attend la réponse complète)
$ozw672_type_appareil = 'RVS';                 // Type de la carte de régulation à repérer dans devicelist/list (ex : "RVS21")
$ozw672_type_serveur = 'OZW672';               // Type du webserver lui-même dans devicelist/list (ex : "OZW672.01")
$ozw672_nom_arbre = 'Web';                     // TreeName pour device_root : 'Web' (arbre d'exploitation web) ou 'Mobile' (pages d'état smartphone, sans paramètres)
$ozw672_nom_arbre_serveur = 'Web';             // TreeName pour l'arbre de menus propre du serveur (device_root avec le SerialNr du OZW672)

// ============================ FICHIERS DE LA FONCTIONNALITÉ ============================

// Répertoire de sortie des CSV de paramètres : sous-répertoire IMPOSÉ Parametres
// du stockage des données (paramètre REPERTOIRE_DONNEES, chargeur de
// configuration) ; les chemins dérivés ci-dessous en proviennent, ils restent des
// variables car Moteur_Inventaire.php les relie par global
$repertoire_parametres = repertoireDonnees('Parametres');

// Mode « inventaire complet PAC » : CSV de TOUS les datapoints de l'arbre de la
// carte de régulation, enrichi par correspondance BSB-LAN (calculée par adresse, table
// correspondance_adresses.json) et par la notice (alfea_extensa_parametres.json)
$prefixe_fichier_inventaire_complet = 'inventaire_complet_PAC_';

// Snapshot JSON des réponses brutes de la PAC (datapoint_desc + read_datapoint par datapoint), réécrit à chaque run
$cache_inventaire_complet_json = $repertoire_parametres . 'cache_inventaire_complet_ozw672.json';

// Mode « inventaire du serveur » : CSV de TOUS les datapoints de l'arbre propre
// du OZW672, SANS appariement BSB-LAN ni notice (les réglages de l'interface web du serveur
// — réseau, mail, tendances, utilisateurs — ne sont pas exposés par l'API documentée)
$prefixe_fichier_inventaire_serveur = 'inventaire_complet_serveur_';

// Snapshot JSON des réponses brutes du serveur (datapoint_desc + read_datapoint par datapoint), réécrit à chaque run
$cache_inventaire_serveur_json = $repertoire_parametres . 'cache_inventaire_serveur_ozw672.json';

// Fichier verrou empêchant deux sauvegardes simultanées (commun aux deux cibles : le bus et
// le webserver ne doivent jamais être interrogés par deux inventaires en même temps)
$fichier_verrou_sauvegarde = $repertoire_parametres . 'sauvegarde_parametres.lock';

// Fichier de demande d'arrêt : créé par Arret_Inventaire.php (bouton « Arrêter » de la page
// de progression) et détecté par le moteur ENTRE deux lectures de datapoints — aucun impact
// sur le rythme des requêtes envoyées au webserver (séquentiel strict inchangé)
$fichier_arret_sauvegarde = $repertoire_parametres . 'arret_inventaire.request';

// ============================ RÉGLAGES DE LA BOUCLE DE LECTURE ============================

$delai_inter_requetes_ms = 0;                  // Délai additionnel optionnel entre 2 lectures de paramètres (ms) ; 0 = séquentiel strict seul
$nb_essais_lecture = 2;                        // Nombre d'essais de lecture d'un paramètre avant de passer au suivant

?>
