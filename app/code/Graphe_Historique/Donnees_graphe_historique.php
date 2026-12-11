<?php

/**
 * =====================================================================
 *  Donnees_graphe_historique.php - Récupération des données pour le graphique historique
 * 
 *  Ce script récupère les données de température et d'état de la PAC depuis la base MySQL
 *  pour la période sélectionnée par l'utilisateur, puis les formate en JSON pour affichage
 *  dans le graphique historique.
 * 
 *  Données récupérées :
 *  - Date/heure (champ01)
 *  - Températures extérieures et intérieures (champ09 à champ17)
 *  - État des résistances (champ20 à champ22)
 * =====================================================================
 */

// Inclusion des variables MySQL
	include_once __DIR__ . '/../Variables/Variables_Donnees.php';
      include_once __DIR__ . '/../Variables/Variables_Graphes.php';
      include_once __DIR__ . '/../Utils/DatabaseUtils.php';

// Identification de la base (paramètres TABLE et DB du chargeur de
// configuration) : interrogée dans la requête et citée dans les messages d'erreur
$table = valeurConfiguration('parametre', 'TABLE');
$db = valeurConfiguration('parametre', 'DB');

// ============================ CONNEXION MySQL ============================

$dbb = obtenirConnexionMySQL();

// ============================ REQUÊTE PRINCIPALE ============================

// Requête de récupération des données du dernier mois
// Sélection des champs nécessaires pour le graphique historique
// Les relevés dont toutes les valeurs sont à 0 sont exclus : physiquement impossibles
// (toutes températures et états exactement à 0), ils correspondent à des enregistrements
// effectués pendant que le boîtier de régulation était hors ligne : sans exclusion,
// ces points isolés dessineraient des descentes à 0 sur toutes les courbes
// à ces périodes.
// Requête PRÉPARÉE : les bornes de période
// sont liées en paramètres « ? » via la fonction partagée executerRequetePreparee()
// — aucune interpolation de donnée du navigateur dans le SQL.
// Les noms de champs et de table viennent de la configuration serveur (liste
// blanche), ils restent interpolés en toute sécurité
$requete_principale = "SELECT $champ01, $champ09, $champ10, $champ11, $champ12, $champ13, $champ14, $champ15, $champ16, $champ17, $champ20, $champ21, $champ22
                       FROM $table
                       WHERE $champ01 BETWEEN ? AND ?
                         AND NOT ($champ09 = 0 AND $champ10 = 0 AND $champ11 = 0 AND $champ12 = 0 AND $champ13 = 0 AND $champ14 = 0 AND $champ15 = 0 AND $champ16 = 0 AND $champ17 = 0 AND $champ20 = 0 AND $champ21 = 0 AND $champ22 = 0)
                       ORDER BY $champ01";

// Récupération de toutes les valeurs de température dans un tableau
$resultat = executerRequetePreparee($dbb, $requete_principale, 'ss', array($Date_Debut_graphe_string, $Date_Fin_graphe_string), 'Erreur lors de la récupération des données de températures de la table "' . $table . '" de la base de données "' . $db . '"');

// Échec de la requête préparée : null est renvoyé (l'échec est déjà journalisé
// en ERREUR par executerRequetePreparee) — message générique à l'écran, sans
// détail technique ni valeur de saisie, et arrêt propre de la page
if ($resultat === null) {
    echo 'Erreur lors de la récupération des données du graphe. Consultez le journal de l\'application.';
    fermerConnexionMySQL($dbb);
    exit;
}

// ============================ TRAITEMENT DES DONNÉES ============================

$i = 0;
$donnees_graphe_php = [];

while($ligne = mysqli_fetch_array($resultat)):              // Bouclage temps qu'il y a une ligne de résultat

      $Unix_timestamp = strtotime($ligne[$champ01]);        // Conversion du temps 'Datetime' en format 'Unix timestamp'


      // Création du tableau contenant toutes les valeurs
      // Format : [timestamp, température extérieure, température départ PAC, température retour PAC, ...]
      $donnees_graphe_php[$i] = array($Unix_timestamp * 1000, // Conversion du temps 'Unix timestamp' en temps 'Javascript'
                                    (float)$ligne[$champ09],
                                    (float)$ligne[$champ10],
                                    (float)$ligne[$champ11],
                                    (float)$ligne[$champ12],
                                    (float)$ligne[$champ13],
                                    (float)$ligne[$champ14],
                                    (float)$ligne[$champ15],
                                    (float)$ligne[$champ16],
                                    (float)$ligne[$champ17],
                                    ((float)$ligne[$champ20] + (float)$ligne[$champ21]),
                                    (float)$ligne[$champ22]);
      $i++;

endwhile;

// Trace DEBUG : requête SQL exécutée (espaces multiples compactées
// pour rester lisible dans le journal) et nombre de relevés ramenés par les filtres
journaliser('Requête historique exécutée : ' . compacterRequeteSql($requete_principale)
    . ' — ' . count($donnees_graphe_php) . ' relevé(s) ramené(s)', 'DEBUG');

// ============================ FORMATAGE JSON ============================

// Formattage du tableau en format JSON pour le graphique
// Ce JSON sera utilisé par le JavaScript pour afficher le graphique
$Donnees_graphe_json = json_encode($donnees_graphe_php);

// ============================ FINALISATION ============================

fermerConnexionMySQL($dbb);

?>
