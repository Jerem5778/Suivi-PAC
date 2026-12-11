<?php

/**
 * =====================================================================
 *  OzwApiUtils.php - Client HTTP partagé de l'API Web du serveur OZW672
 *
 *  Ce fichier ne garde que les fonctions PARTAGÉES entre la sauvegarde des
 *  paramètres et les pages de configuration (test de connexion OZW672) :
 *  le client HTTP brut et la vérification des réponses. Les fonctions
 *  métier du webserver (disponibilité, session, appareils, arbre de menus,
 *  datapoints), utilisées par la seule sauvegarde des paramètres, vivent
 *  dans app/code/Sauvegarde_Parametres/Webserver_Ozw672.php.
 *
 *  Fonctions disponibles :
 *  - requeteGetOzw672() : Envoie une requête HTTP GET à l'API (bloquante, un seul datapoint par requête)
 *  - reussiteReponseOzw672() : Vérifie le champ Result.Success d'une réponse
 *
 *  Règles issues de l'analyse fonctionnelle (documentation/Sauvegarde_Parametres.md §7) :
 *  - Lecture seule : uniquement des GET, jamais write_datapoint
 *  - Uniquement la variante indirecte via l'arbre de menus, jamais les services _direct
 *  - Séquentiel strict : chaque requête est bloquante (cURL attend la réponse complète ou le timeout)
 * =====================================================================
 */

include_once __DIR__ . '/../Variables/Variables_Sauvegarde.php';

// Chargeur de configuration : adresse IP du webserver et identifiants
// lus via les fonctions partagées, jamais par des constantes ou des variables globales
include_once __DIR__ . '/ConfigurationUtils.php';

// Journalisation : chaque échec de requête HTTP est tracé en ERREUR
include_once __DIR__ . '/JournalUtils.php';

/**
 * Envoie une requête HTTP GET à l'API du OZW672 et attend la réponse complète.
 *
 * L'appel est bloquant : curl_exec() ne rend la main qu'une fois la réponse HTTP
 * entièrement reçue, ou après expiration du timeout. Il n'y a donc jamais deux
 * requêtes simultanées (séquentiel strict).
 *
 * Chaque échec est tracé dans le journal au niveau ERREUR : le
 * code d'erreur cURL (timeout, DNS, réseau...), le code HTTP reçu et le
 * service appelé permettent de distinguer la cause exacte de l'échec — les
 * erreurs sont TOUJOURS historisées, quel que soit le niveau de détails.
 *
 * @param string $service Le service appelé (ex : 'auth/login.json', 'menutree/list.json')
 * @param array $parametres Les paramètres de la requête (ex : ['SessionId' => $sessionId, 'Id' => 878])
 * @param string|null $adresseIp Adresse IP à utiliser à la place du paramètre OZW672_IP
 *                             (test de connexion depuis les pages de
 *                             configuration) ; null = paramètre chargé
 * @return array|null La réponse décodée (tableau associatif), ou null si échec
 *                    (timeout, code HTTP != 200, réponse non JSON)
 */
function requeteGetOzw672(string $service, array $parametres = [], ?string $adresseIp = null): ?array
{
    global $ozw672_timeout_connexion_s, $ozw672_timeout_requete_s;

    $url = 'https://' . ($adresseIp ?? valeurConfiguration('parametre', 'OZW672_IP')) . '/api/' . $service;
    if (!empty($parametres)) {
        $url .= '?' . http_build_query($parametres);
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT  => $ozw672_timeout_connexion_s,
        CURLOPT_TIMEOUT         => $ozw672_timeout_requete_s,
        // Certificat HTTPS auto-signé du OZW672 : vérification désactivée côté client (LAN uniquement)
        CURLOPT_SSL_VERIFYPEER  => false,
        CURLOPT_SSL_VERIFYHOST  => 0,
        CURLOPT_HTTPHEADER      => array('Accept: application/json'),
    ));

    $reponse = curl_exec($curl);
    $codeHttp = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $numeroErreur = curl_errno($curl);
    $messageErreur = curl_error($curl);
    curl_close($curl);

    // Échec réseau (timeout inclus) ou code HTTP différent de 200 : la requête est considérée en échec
    if ($reponse === false || $numeroErreur !== 0 || $codeHttp !== 200) {
        // Trace ERREUR : les erreurs sont TOUJOURS historisées, quel que
        // soit le niveau de détails — code cURL + message + code HTTP : distingue
        // un timeout (CURLE_OPERATION_TIMEDOUT = 28) d'un webserver injoignable
        // (code HTTP différent de 200) ou d'une coupure réseau
        journaliser('Requête OZW672 en échec [' . $service . '] : code cURL '
            . $numeroErreur . ' (' . $messageErreur . '), code HTTP ' . $codeHttp, 'ERREUR');
        return null;
    }

    // Réponse reçue mais non décodable en JSON (page HTML d'erreur du serveur, corps vide...)
    $json = json_decode($reponse, true);
    if (!is_array($json)) {
        // Trace ERREUR : les erreurs sont TOUJOURS historisées, quel que
        // soit le niveau de détails — le code HTTP était pourtant 200, seule la
        // nature du corps reçu explique l'échec
        journaliser('Réponse OZW672 non JSON [' . $service . '] : code HTTP '
            . $codeHttp . ', ' . strlen((string) $reponse) . ' octets reçus', 'ERREUR');
        return null;
    }
    return $json;
}

/**
 * Vérifie qu'une réponse de l'API s'est bien déroulée (champ Result.Success).
 *
 * @param array|null $reponse La réponse décodée de l'API
 * @return bool True si Result.Success vaut "true", false sinon
 */
function reussiteReponseOzw672(?array $reponse): bool
{
    return is_array($reponse)
        && isset($reponse['Result']['Success'])
        && strcasecmp((string) $reponse['Result']['Success'], 'true') === 0;
}







?>
