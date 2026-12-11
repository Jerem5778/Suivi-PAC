<?php

/**
 * =====================================================================
 *  Variables_Donnees.php - Configuration des variables et constantes globales
 *
 *  Ce fichier centralise toutes les configurations nécessaires au fonctionnement
 *  de l'application PAC (Pompe à Chaleur).
 *
 *  Contient :
 *  - Chargeur de configuration : tri des mails, chemins des répertoires
 *    des fichiers CSV et configuration MySQL ne sont pas lus directement
 *    dans ce fichier — chaque consommateur passe par la fonction partagée
 *    valeurConfiguration() de ConfigurationUtils.php (une fonction
 *    paramétrée unique remplace la paire parametre()/secret())
 *  - Définition des noms de champs de la table MySQL
 * =====================================================================
 */

// Chargeur de configuration : unique point d'accès aux paramètres
// fonctionnels (SERVEUR_IMAP, REPERTOIRE, HOST, DB, TABLE...) et aux secrets
// (les fichiers JSON de configuration vivent dans private/ — jamais versionnés)
include_once __DIR__ . '/../Utils/ConfigurationUtils.php';

// ============================ NOMS DES CHAMPS MySQL ============================

// ============================ NOMS DES CHAMPS MySQL ============================

// Champs de la base de données tendancespac
$champ01 = 'Jour';
$champ02 = 'Consigne_ambiante_confort';
$champ03 = 'Consigne_ambiante_reduite';
$champ04 = 'Consigne_ambiante_horsgel';
$champ05 = 'Consigne_nominale_ECS';
$champ06 = 'Consigne_reduite_ECS';
$champ07 = 'Pente';
$champ08 = 'Translation';
$champ09 = 'Consigne_actuelle_ambiante';
$champ10 = 'Consigne_actuelle_ECS';
$champ11 = 'Consigne_PAC';
$champ12 = 'Temperature_exterieure';
$champ13 = 'Temperature_ambiante_reelle';
$champ14 = 'Temperature_depart';
$champ15 = 'Temperature_retour';
$champ16 = 'Temperature_ECS';
$champ17 = 'Modulation';
$champ18 = 'Regime_chauffe';
$champ19 = 'Regime_ECS';
$champ20 = 'Etat_resistance_1';
$champ21 = 'Etat_resistance_2';
$champ22 = 'Etat_resistance_ECS';
$champ23 = 'Etat_PAC';
$champ24 = 'Etat_ECS';

?>
