<?php

/**
 * =====================================================================
 *  Webserver_Ozw672.php - Fonctions métier du webserver OZW672 (sauvegarde)
 *
 *  Ces fonctions ne servent qu'à la SAUVEGARDE des paramètres
 *  (Sauvegarde_Complete.php et Moteur_Inventaire.php, seuls consommateurs).
 *  Le client HTTP partagé (requeteGetOzw672(), reussiteReponseOzw672()),
 *  utilisé aussi par le test de connexion des pages de configuration,
 *  est inclus depuis Utils/ (OzwApiUtils.php) : aucune fonction n'est dupliquée.
 *
 *  Règles de l'analyse fonctionnelle (documentation/Sauvegarde_Parametres.md §7) :
 *  - Lecture seule : uniquement des GET, jamais write_datapoint
 *  - Uniquement la variante indirecte via l'arbre de menus, jamais les services _direct
 *  - Séquentiel strict : chaque requête est bloquante (cURL attend la réponse complète ou le timeout)
 *
 *  Fonctions disponibles :
 *  - ouvrirSessionOzw672() : Authentification, renvoie le SessionId
 *  - listerAppareilsOzw672() : Liste les appareils du bus LPB/BSB (devicelist/list)
 *  - obtenirRacineArbreOzw672() : Renvoie l'Id de la racine de l'arbre de menus (device_root)
 *  - parcourirArbreOzw672() : Parcours récursif de l'arbre de menus (menutree/list)
 *  - decrireDatapointOzw672() : Description d'un datapoint avec sa valeur courante (datapoint_desc)
 * =====================================================================
 */

// Client HTTP partagé du webserver : inclut le chargeur de
// configuration (adresse IP, identifiants), la journalisation des échecs
// de requête et les délais d'attente de Variables_Sauvegarde.php
include_once __DIR__ . '/../Utils/OzwApiUtils.php';

/**
 * Authentification auprès du webserver (service /api/auth/login.json).
 *
 * @return string|null Le SessionId de la session ouverte, ou null en cas d'échec
 */
function ouvrirSessionOzw672(): ?string
{
    $reponse = requeteGetOzw672('auth/login.json', array(
        'user' => valeurConfiguration('secret', 'OZW672_UTILISATEUR'),
        'pwd'  => valeurConfiguration('secret', 'OZW672_MOTDEPASSE'),
    ));

    if (!reussiteReponseOzw672($reponse) || empty($reponse['SessionId'])) {
        return null;
    }
    return (string) $reponse['SessionId'];
}

/**
 * Liste les appareils connectés au bus LPB/BSB (service /api/devicelist/list.json).
 *
 * Chaque appareil fournit : Name, Addr, Type, SerialNr, TreeDate, TreeTime, TreeGenerated.
 *
 * @param string $sessionId Le SessionId de la session courante
 * @return array|null Le tableau des appareils, ou null en cas d'échec
 */
function listerAppareilsOzw672(string $sessionId): ?array
{
    $reponse = requeteGetOzw672('devicelist/list.json', array('SessionId' => $sessionId));

    if (!reussiteReponseOzw672($reponse) || !isset($reponse['Devices']) || !is_array($reponse['Devices'])) {
        return null;
    }
    return $reponse['Devices'];
}

/**
 * Retourne l'Id de la racine de l'arbre de menus d'un appareil (service /api/menutree/device_root.json).
 *
 * @param string $sessionId Le SessionId de la session courante
 * @param string $numeroSerie Le SerialNr de l'appareil (la PAC)
 * @param string $nomArbre Le TreeName à utiliser (ex : 'Mobile')
 * @return int|null L'Id de la racine, ou null en cas d'échec
 */
function obtenirRacineArbreOzw672(string $sessionId, string $numeroSerie, string $nomArbre): ?int
{
    $reponse = requeteGetOzw672('menutree/device_root.json', array(
        'SessionId'    => $sessionId,
        'SerialNumber' => $numeroSerie,
        'TreeName'     => $nomArbre,
    ));

    if (!reussiteReponseOzw672($reponse) || !isset($reponse['TreeItem']['Id'])) {
        return null;
    }
    return (int) $reponse['TreeItem']['Id'];
}

/**
 * Parcourt récursivement l'arbre de menus d'un appareil (service /api/menutree/list.json)
 * et construit l'inventaire de tous les datapoints disponibles.
 *
 * Les WidgetItems (zone d'état, lecture seule) ne sont pas des paramètres : ils sont ignorés.
 * Seuls les DatapointItems sont collectés. Le parcours est strictement séquentiel :
 * une seule requête menutree/list à la fois, la réponse attendue avant d'explorer le noeud suivant.
 *
 * @param string $sessionId Le SessionId de la session courante
 * @param int $idRacine L'Id de la racine de l'arbre (renvoyé par obtenirRacineArbreOzw672)
 * @param array $diagnostic Renseigné pendant le parcours (passé par référence) :
 *                          noeuds visités, sous-menus, widgets et datapoints vus,
 *                          extrait de la réponse du noeud racine (diagnostic d'inventaire vide) ;
 *                          flag « interrompu » à true si le parcours a été arrêté par le callback
 * @param callable|null $doitSArreter Callback optionnel d'arrêt à la demande : interrogé
 *                          entre deux noeuds (aucun impact sur le rythme des requêtes) ;
 *                          renvoie true pour arrêter le parcours (retour de l'inventaire partiel
 *                          avec $diagnostic['interrompu'] = true, sans erreur)
 * @return array|null L'inventaire des datapoints (tableau de tableaux associatifs), ou null en cas d'échec
 */
function parcourirArbreOzw672(string $sessionId, int $idRacine, array &$diagnostic, ?callable $doitSArreter = null): ?array
{
    $inventaire = array();
    $file = array(array('id' => $idRacine, 'chemin' => array()));     // pile de parcours (itératif, évite la récursivité profonde)

    $diagnostic = array(
        'noeudsVisites' => 0,
        'sousMenus'     => 0,
        'widgets'       => 0,
        'datapoints'    => 0,
        'reponseRacine' => '',
    );

    while (!empty($file)) {
        $noeud = array_shift($file);
        $idNoeud = (int) $noeud['id'];

        // Arrêt à la demande (vérifié entre deux noeuds : aucun impact sur le rythme des
        // requêtes) : le parcours s'arrête sans erreur, le diagnostic porte le flag
        if ($doitSArreter !== null && $doitSArreter()) {
            $diagnostic['interrompu'] = true;
            return $inventaire;
        }

        $reponse = requeteGetOzw672('menutree/list.json', array('SessionId' => $sessionId, 'Id' => $idNoeud));

        if (!reussiteReponseOzw672($reponse)) {
            return null;      // échec du parcours : l'inventaire incomplet n'est pas exploitable
        }

        // Compteurs de diagnostic : distinguent un arbre réellement vide d'un arbre composé
        // uniquement de widgets (ex : pages d'état de l'arbre Mobile)
        $diagnostic['noeudsVisites']++;
        if ($diagnostic['noeudsVisites'] === 1) {
            $diagnostic['reponseRacine'] = substr((string) json_encode($reponse), 0, 800);
        }
        $diagnostic['widgets'] += count($reponse['WidgetItems'] ?? array());

        // Collecte des datapoints de ce noeud
        $datapoints = $reponse['DatapointItems'] ?? array();
        $diagnostic['datapoints'] += count($datapoints);
        foreach ($datapoints as $datapoint) {
            if (!isset($datapoint['Id'])) {
                continue;
            }
            $inventaire[] = array(
                'id'           => (int) $datapoint['Id'],
                'adresse'      => isset($datapoint['Address']) ? (string) $datapoint['Address'] : '',
                'dpSubKey'     => isset($datapoint['DpSubKey']) ? (string) $datapoint['DpSubKey'] : '',
                'writeAccess'  => isset($datapoint['WriteAccess']) ? (string) $datapoint['WriteAccess'] : '',
                'nomLong'      => isset($datapoint['Text']['Long']) ? (string) $datapoint['Text']['Long'] : '',
                'nomCourt'     => isset($datapoint['Text']['Short']) ? (string) $datapoint['Text']['Short'] : '',
                'chemin'       => implode(' > ', $noeud['chemin']),
            );
        }

        // Exploration des sous-menus
        $menuItems = $reponse['MenuItems'] ?? array();
        $diagnostic['sousMenus'] += count($menuItems);
        foreach ($menuItems as $menuItem) {
            if (!isset($menuItem['Id'])) {
                continue;
            }
            $chemin = $noeud['chemin'];
            if (!empty($menuItem['Text']['Long'])) {
                $chemin[] = (string) $menuItem['Text']['Long'];
            }
            $file[] = array('id' => (int) $menuItem['Id'], 'chemin' => $chemin);
        }
    }

    return $inventaire;
}

/**
 * Retourne la description complète d'un datapoint avec sa valeur courante
 * (service /api/menutree/datapoint_desc.json, §2.9.7 de la doc de divulgation).
 *
 * La "Present value" est renvoyée dans la même réponse que les métadonnées :
 * un seul appel suffit pour obtenir tout ce qui est nécessaire à la ligne CSV.
 *
 * @param string $sessionId Le SessionId de la session courante
 * @param int $idDatapoint L'Id du datapoint dans l'arbre de menus
 * @return array|null Le contenu de "Description", ou null en cas d'échec
 */
function decrireDatapointOzw672(string $sessionId, int $idDatapoint): ?array
{
    $reponse = requeteGetOzw672('menutree/datapoint_desc.json', array(
        'SessionId' => $sessionId,
        'Id'       => $idDatapoint,
    ));

    if (!reussiteReponseOzw672($reponse) || !isset($reponse['Description'])) {
        return null;
    }
    return $reponse['Description'];
}

?>
