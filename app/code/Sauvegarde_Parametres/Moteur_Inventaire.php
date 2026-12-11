<?php

/**
 * =====================================================================
 *  Moteur_Inventaire.php - Moteur commun d'inventaire des datapoints
 *
 *  Regroupe tout ce qui est partagé entre l'inventaire des paramètres de
 *  la PAC (carte de régulation RVS) et celui du serveur OZW672 lui-même
 *  (arbre de menus propre du webserver) :
 *  - bilan / page de progression : délégués au flux d'événements commun
 *    (app/code/Utils/FluxProgressionUtils.php, partagé avec l'import des mails,
 *    barre pilotée par le nombre de datapoints) ;
 *  - fichier verrou (une seule opération simultanée sur le webserver) ;
 *  - résolution d'un appareil dans devicelist et parcours de son arbre ;
 *  - boucle de lecture (datapoint_desc + read_datapoint, avec relance de session) ;
 *  - construction des lignes CSV (PAC : avec correspondances BSB-LAN et
 *    notice ; Serveur : sans aucun appariement) ;
 *  - écriture du CSV et du snapshot JSON.
 *
 *  Règles inchangées : lecture seule, uniquement la variante indirecte via
 *  l'arbre de menus (jamais de services _direct, jamais write_datapoint).
 *  Séquentiel strict : une seule requête à la fois, réponse attendue avant
 *  la suivante.
 * =====================================================================
 */

include_once __DIR__ . '/Webserver_Ozw672.php'; // client HTTP partagé + fonctions webserver de la sauvegarde
include_once __DIR__ . '/../Utils/FluxProgressionUtils.php';
include_once __DIR__ . '/../Utils/ConfigurationUtils.php';
include_once __DIR__ . '/../Utils/JournalUtils.php';
// Opérations fichiers partagées : création de répertoire
include_once __DIR__ . '/../Utils/FichiersUtils.php';


/**
 * Vérifie que la configuration minimale est présente (secrets OZW672_UTILISATEUR
 * et OZW672_MOTDEPASSE du chargeur de configuration).
 *
 * @return void
 */
function verifierConfigurationOzw672(): void
{
    if (!valeurConfigurationRenseignee('secret', 'OZW672_UTILISATEUR') || !valeurConfigurationRenseignee('secret', 'OZW672_MOTDEPASSE')) {
        afficherBilanFlux('Inventaire complet : configuration incomplète', array(), array(
            'Les secrets OZW672_UTILISATEUR et OZW672_MOTDEPASSE ne sont pas renseignés dans la configuration.',
            'Les renseigner puis relancer (chargeur de configuration ConfigurationUtils.php).',
        ));
    }

    // Sans répertoire de stockage des données, les CSV de sauvegarde n'ont nulle
    // part où être écrits (le sous-répertoire imposé Parametres en dépend)
    if (repertoireDonnees('Parametres') === '') {
        afficherBilanFlux('Inventaire complet : configuration incomplète', array(), array(
            'Le paramètre REPERTOIRE_DONNEES n\'est pas renseigné dans la configuration : les CSV de sauvegarde n\'ont nulle part où être écrits.',
            'Le renseigner puis relancer (chargeur de configuration ConfigurationUtils.php).',
        ));
    }
}

/**
 * Prépare le répertoire de sortie et pose le fichier verrou (une seule
 * opération simultanée sur le webserver). Le verrou est supprimé à la fin
 * du script, même en cas d'arrêt prématuré (register_shutdown_function).
 *
 * @return void
 */
function preparerEnvironnementSauvegarde(): void
{
    global $repertoire_parametres, $fichier_verrou_sauvegarde, $fichier_arret_sauvegarde;

    // Répertoire de sortie (créé s'il n'existe pas encore, fonction partagée
    // creerRepertoireSiAbsent(), permissions harmonisées à 0770)
    if (!creerRepertoireSiAbsent($repertoire_parametres)) {
        afficherBilanFlux('Inventaire complet : impossible', array(), array(
            'Impossible de créer le répertoire de sortie : ' . $repertoire_parametres,
        ));
    }

    // Trace DEBUG : répertoire de sortie prêt pour l'inventaire
    journaliser('Répertoire de sortie de l\'inventaire : ' . $repertoire_parametres, 'DEBUG');

    // Fichier verrou : une seule opération simultanée sur le webserver
    if (file_exists($fichier_verrou_sauvegarde)) {
        afficherBilanFlux('Inventaire complet : impossible', array(), array(
            'Une sauvegarde ou un inventaire est déjà en cours (fichier verrou présent).',
            'Attendre la fin de l\'opération en cours avant de relancer.',
        ));
    }

    // Pose du verrou : création EXCLUSIVE (mode 'x' de fopen : échec si le fichier
    // existe déjà, y compris si une autre instance vient de le créer entre-temps).
    // Le résultat est vérifié : si le verrou ne peut pas être créé (répertoire non
    // accessible en écriture, synchronisation Google Drive, antivirus...),
    // l'inventaire est refusé plutôt que lancé sans protection du bus.
    $verrou = @fopen($fichier_verrou_sauvegarde, 'x');
    if ($verrou === false) {
        afficherBilanFlux('Inventaire complet : impossible', array(), array(
            'Impossible de créer le fichier verrou : ' . $fichier_verrou_sauvegarde,
            'Soit une sauvegarde ou un inventaire vient de démarrer, soit le répertoire n\'est pas accessible en écriture (synchronisation Google Drive, antivirus...).',
            'Si aucun inventaire n\'est en cours, supprimer le fichier verrou puis relancer.',
        ));
    }
    fwrite($verrou, date('d/m/Y H:i:s') . ' — inventaire en cours');
    fclose($verrou);

    // Trace DEBUG : verrou posé (une seule opération à la fois sur le webserver)
    journaliser('Verrou posé : ' . $fichier_verrou_sauvegarde, 'DEBUG');

    // Nettoyage d'une éventuelle demande d'arrêt résiduelle d'un run précédent :
    // le fichier de demande d'arrêt n'a de sens que pendant un inventaire en cours
    if (file_exists($fichier_arret_sauvegarde)) {
        @unlink($fichier_arret_sauvegarde);
    }

    // Trace DEBUG : demande d'arrêt résiduelle d'un run précédent nettoyée
    journaliser('Demande d\'arrêt résiduelle supprimée : ' . $fichier_arret_sauvegarde, 'DEBUG');

    // Suppression du verrou et d'une éventuelle demande d'arrêt à la fin du script,
    // même en cas d'arrêt prématuré (arrêt demandé, erreur, timeout...)
    register_shutdown_function(function () use ($fichier_verrou_sauvegarde, $fichier_arret_sauvegarde) {
        if (file_exists($fichier_verrou_sauvegarde)) {
            @unlink($fichier_verrou_sauvegarde);
        }
        if (file_exists($fichier_arret_sauvegarde)) {
            @unlink($fichier_arret_sauvegarde);
        }
    });
}


// ============================ PRÉPARATION D'UN INVENTAIRE ============================

/**
 * Repère un appareil dans la liste renvoyée par devicelist/list.
 *
 * @param array $appareils La liste des appareils du bus (retour de listerAppareilsOzw672)
 * @param string $filtreType Le type recherché (ex : 'RVS' pour la PAC, 'OZW672' pour le serveur)
 * @param string $libelle Le libellé de la cible (messages d'erreur)
 * @return array L'appareil trouvé (le script est arrêté sinon)
 */
function resoudreAppareilOzw672(array $appareils, string $filtreType, string $libelle): array
{
    foreach ($appareils as $appareil) {
        if (isset($appareil['Type']) && stripos((string) $appareil['Type'], $filtreType) !== false) {
            return $appareil;
        }
    }
    afficherBilanFlux('Inventaire complet : impossible', array(), array(
        'Aucun appareil de type "' . $filtreType . '" (' . $libelle . ') n\'a été trouvé sur le bus.',
    ));
}

/**
 * Prépare l'inventaire d'une cible : résolution de l'appareil, racine de l'arbre
 * de menus, parcours complet. Aucune lecture de datapoint à ce stade : la page
 * de progression n'est démarrée qu'une fois le nombre total de datapoints connu
 * (toutes cibles confondues).
 *
 * @param string $sessionId Le SessionId de la session courante
 * @param array $appareils La liste des appareils du bus (retour de listerAppareilsOzw672)
 * @param string $filtreType Le type de l'appareil à repérer dans devicelist/list
 * @param string $nomArbre Le TreeName à utiliser (ex : 'Web')
 * @param string $libelle Le libellé de la cible (ex : 'PAC', 'Serveur OZW672')
 * @param callable|null $doitSArreter Callback optionnel d'arrêt à la demande (bouton
 *                        « Arrêter »), transmis au parcours d'arbre : le parcours
 *                        s'arrête entre deux noeuds, sans erreur
 * @return array Préparation : identité de l'appareil, diagnostic de parcours et inventaire
 *                des datapoints — ou tableau ['interrompu' => true] si arrêt demandé
 */
function preparerInventaireAppareil(string $sessionId, array $appareils, string $filtreType, string $nomArbre, string $libelle, ?callable $doitSArreter = null): array
{
    $appareil = resoudreAppareilOzw672($appareils, $filtreType, $libelle);

    $numeroSerie = (string) ($appareil['SerialNr'] ?? '');

    $idRacine = obtenirRacineArbreOzw672($sessionId, $numeroSerie, $nomArbre);
    if ($idRacine === null) {
        afficherBilanFlux('Inventaire complet : impossible', array(), array(
            '[' . $libelle . '] Impossible d\'obtenir la racine de l\'arbre de menus (service /api/menutree/device_root.json, TreeName = ' . $nomArbre . ').',
        ));
    }

    $diagnosticParcours = array();
    $inventaire = parcourirArbreOzw672($sessionId, $idRacine, $diagnosticParcours, $doitSArreter);
    if (!empty($diagnosticParcours['interrompu'])) {
        // Arrêt demandé pendant le parcours de l'arbre : pas d'erreur, l'inventaire
        // partiel n'est pas exploitable (aucune donnée collectée, aucun CSV écrit)
        return array('interrompu' => true);
    }
    if ($inventaire === null) {
        afficherBilanFlux('Inventaire complet : impossible', array(), array(
            '[' . $libelle . '] Échec du parcours de l\'arbre de menus (service /api/menutree/list.json).',
        ));
    }
    if (empty($inventaire)) {
        afficherBilanFlux('Inventaire complet : impossible', array(), array(
            '[' . $libelle . '] L\'arbre de menus ne contient aucun datapoint (inventaire vide).',
            'Diagnostic du parcours (TreeName = ' . $nomArbre . ') : '
                . (int) ($diagnosticParcours['noeudsVisites'] ?? 0) . ' noeud(s) visité(s), '
                . (int) ($diagnosticParcours['sousMenus'] ?? 0) . ' sous-menu(s), '
                . (int) ($diagnosticParcours['widgets'] ?? 0) . ' widget(s), '
                . (int) ($diagnosticParcours['datapoints'] ?? 0) . ' datapoint(s).',
            'Pistes : vérifier le niveau du compte applicatif sur le webserver (recommandé : Service) et le TreeName (valeurs supportées : Web ou Mobile).',
        ));
    }

    return array(
        'nomAppareil' => (string) ($appareil['Name'] ?? ''),
        'numeroSerie' => $numeroSerie,
        'treeDate'    => (string) ($appareil['TreeDate'] ?? ''),
        'treeTime'    => (string) ($appareil['TreeTime'] ?? ''),
        'nomArbre'    => $nomArbre,
        'diagnostic'  => $diagnosticParcours,
        'inventaire'  => $inventaire,
    );
}

// ============================ COLLECTE ET EXPORT ============================

/**
 * Lit un datapoint avec les 2 requêtes de lecture (maximum d'informations) :
 * datapoint_desc (métadonnées + valeur courante, §2.9.7) puis read_datapoint
 * (valeur courante brute, §2.9.5). En cas d'échec, la session est rouverte
 * avant l'essai suivant.
 *
 * @param string $sessionId Le SessionId de la session courante (peut être renouvelé)
 * @param int $idDatapoint L'Id du datapoint dans l'arbre de menus
 * @return array Tableau ['desc' => ?array, 'read' => ?array] (null si échec d'une requête)
 */
function lireDatapointOzw672(string &$sessionId, int $idDatapoint): array
{
    global $nb_essais_lecture;

    // --- Requête 1 : datapoint_desc (métadonnées + valeur courante, §2.9.7) ---
    $description = null;
    for ($essai = 1; $essai <= $nb_essais_lecture; $essai++) {
        $description = decrireDatapointOzw672($sessionId, $idDatapoint);
        if ($description !== null) {
            break;
        }
        if ($essai < $nb_essais_lecture) {
            $nouvelleSession = ouvrirSessionOzw672();
            if ($nouvelleSession !== null) {
                $sessionId = $nouvelleSession;
            }
        }
    }

    // --- Requête 2 : read_datapoint (valeur courante brute, §2.9.5) ---
    $lecture = null;
    for ($essai = 1; $essai <= $nb_essais_lecture; $essai++) {
        $reponse = requeteGetOzw672('menutree/read_datapoint.json', array(
            'SessionId' => $sessionId,
            'Id'        => $idDatapoint,
        ));
        if (reussiteReponseOzw672($reponse) && isset($reponse['Data']) && is_array($reponse['Data'])) {
            $lecture = $reponse['Data'];
            break;
        }
        if ($essai < $nb_essais_lecture) {
            $nouvelleSession = ouvrirSessionOzw672();
            if ($nouvelleSession !== null) {
                $sessionId = $nouvelleSession;
            }
        }
    }

    return array('desc' => $description, 'read' => $lecture);
}

/**
 * Extrait la valeur courante et l'unité d'un datapoint à partir des 2 réponses.
 *
 * Valeur : lecture brute en priorité, sinon valeur renvoyée par datapoint_desc
 * (les Scheduler, RadioButton et états ne renvoient leur valeur que par desc) ;
 * espaces de remplissage du serveur retirés (ex : "       21.5" -> "21.5").
 *
 * @param array $read La réponse de read_datapoint (vide si échec)
 * @param array $desc La réponse de datapoint_desc (vide si échec)
 * @return array Tableau ['valeur' => string, 'unite' => string]
 */
function extraireValeurUnite(array $read, array $desc): array
{
    $valeur = trim(isset($read['Value']) ? (string) $read['Value'] : '');
    if ($valeur === '') {
        $valeur = trim(isset($desc['Value']) ? (string) $desc['Value'] : '');
    }
    $unite = '';
    if (isset($read['Unit']) && (string) $read['Unit'] !== '') {
        $unite = (string) $read['Unit'];
    } elseif (isset($desc['Unit'])) {
        $unite = (string) $desc['Unit'];
    }
    return array('valeur' => $valeur, 'unite' => $unite);
}

/**
 * Construit la ligne CSV d'un datapoint de la PAC (avec appariements) :
 * correspondance BSB-LAN calculée par adresse, notice appariée par numéro
 * de ligne, comparaison valeur courante / réglage de base.
 *
 * @param array $datapoint L'entrée d'inventaire du datapoint (id, adresse, chemin, noms...)
 * @param array $desc La réponse de datapoint_desc (vide si échec)
 * @param string $valeur La valeur courante extraite
 * @param string $unite L'unité extraite
 * @param array $correspondanceBsb La table de correspondance adresses -> lignes BSB-LAN
 * @param array $noticeParLigne La notice de la PAC indexée par numéro de ligne
 * @param int $nbLignesBsb Compteur de datapoints avec ligne BSB-LAN (passé par référence)
 * @param int $nbNoticeAppariees Compteur de datapoints appariés à la notice (passé par référence)
 * @return array La ligne CSV (clés = colonnes de l'en-tête)
 */
function construireLignePac(array $datapoint, array $desc, string $valeur, string $unite, array $correspondanceBsb, array $noticeParLigne, int &$nbLignesBsb, int &$nbNoticeAppariees): array
{
    // Correspondance BSB-LAN calculée par adresse (table distillée versionnée)
    $ligneBsb = '';
    $cleAdresse = normaliserAdresseOzw672((string) $datapoint['adresse']);
    if ($cleAdresse !== '' && isset($correspondanceBsb[$cleAdresse])) {
        $entreeBsb = $correspondanceBsb[$cleAdresse];
        $ligneBsb = (string) ($entreeBsb['ligne'] ?? '');
        if ($ligneBsb !== '') {
            $nbLignesBsb++;
        }
    }

    // Notice : appariement par numéro de ligne (uniquement les lignes entières ;
    // les sous-numéros BSB-LAN comme "501.1" n'ont pas d'équivalent direct)
    $noticeFonction = $noticeNiveau = $noticeBase = $noticeCommentaire = '';
    if ($ligneBsb !== '' && ctype_digit($ligneBsb) && isset($noticeParLigne[$ligneBsb])) {
        $parametre = $noticeParLigne[$ligneBsb];
        $noticeFonction = (string) ($parametre['fonction'] ?? '');
        $noticeNiveau = (string) ($parametre['niveau'] ?? '');
        $noticeBase = (string) ($parametre['reglage_base'] ?? '');
        $noticeCommentaire = (string) ($parametre['commentaire'] ?? '');
        $nbNoticeAppariees++;
    }

    // Comparaison valeur courante <-> réglage de base de la notice
    $comparaison = comparerValeurs($valeur, $noticeBase, (string) ($desc['Type'] ?? ''));

    // CSV simplifié : 13 colonnes, identifiant (ligne BSB-LAN) en premier,
    // chemin dans l'arbre de menus en deuxième
    return array(
        'Ligne_BSB_LAN'       => $ligneBsb,
        'Chemin_Menu'         => $datapoint['chemin'],
        'Nom_Long'            => $datapoint['nomLong'],
        'Notice_Fonction'     => $noticeFonction,
        'Notice_Niveau'       => $noticeNiveau,
        'Unite'               => $unite,
        'Valeur'              => $valeur,
        'Notice_Reglage_Base' => $noticeBase,
        'Comparaison'         => $comparaison,
        'Max'                 => isset($desc['Max']) ? (string) $desc['Max'] : '',
        'Min'                 => isset($desc['Min']) ? (string) $desc['Min'] : '',
        'Adresse'             => $datapoint['adresse'],
        'Notice_Commentaire'  => $noticeCommentaire,
    );
}

/**
 * Construit la ligne CSV d'un datapoint du serveur, sans aucun appariement :
 * toutes les infos disponibles dans l'arbre de menus du OZW672 sont exportées
 * telles quelles (chemin, nom, type, unité, valeur, min/max, adresse, accès en écriture).
 *
 * @param array $datapoint L'entrée d'inventaire du datapoint (id, adresse, chemin, noms...)
 * @param array $desc La réponse de datapoint_desc (vide si échec)
 * @param string $valeur La valeur courante extraite
 * @param string $unite L'unité extraite
 * @return array La ligne CSV (clés = colonnes de l'en-tête)
 */
function construireLigneServeur(array $datapoint, array $desc, string $valeur, string $unite): array
{
    return array(
        'Chemin_Menu'    => $datapoint['chemin'],
        'Nom_Long'       => $datapoint['nomLong'],
        'Type'           => (string) ($desc['Type'] ?? ''),
        'Unite'          => $unite,
        'Valeur'         => $valeur,
        'Min'            => isset($desc['Min']) ? (string) $desc['Min'] : '',
        'Max'            => isset($desc['Max']) ? (string) $desc['Max'] : '',
        'Adresse'        => $datapoint['adresse'],
        'Acces_Ecriture' => $datapoint['writeAccess'],
    );
}

/**
 * Écrit le CSV d'inventaire : UTF-8 avec BOM (ouverture directe dans Excel),
 * séparateur ";" (convention des fichiers existants), en-tête fixe.
 *
 * @param string $cheminCsv Le chemin du fichier CSV à créer
 * @param array $enTete Les colonnes de l'en-tête
 * @param array $lignesCsv Les lignes (tableaux associatifs dont les clés sont les colonnes)
 * @return void (le script est arrêté si le fichier ne peut pas être créé)
 */
function ecrireCsvInventaire(string $cheminCsv, array $enTete, array $lignesCsv): void
{
    $csv = fopen($cheminCsv, 'w');
    if ($csv === false) {
        terminerFluxProgression('fin', 'Inventaire complet : impossible', array(), array(
            'Impossible de créer le fichier CSV : ' . $cheminCsv,
        ));
    }
    fwrite($csv, "\xEF\xBB\xBF");
    fputcsv($csv, $enTete, ';');
    foreach ($lignesCsv as $ligne) {
        $valeurs = array();
        foreach ($enTete as $colonne) {
            $valeurs[] = (string) ($ligne[$colonne] ?? '');
        }
        fputcsv($csv, $valeurs, ';');
    }
    fclose($csv);
}

/**
 * Indique si un arrêt a été demandé depuis la page de progression (bouton
 * « Arrêter ») : le fichier de demande d'arrêt est créé par Arret_Inventaire.php.
 * Vérifié entre deux lectures de datapoints : aucun impact sur le rythme des
 * requêtes envoyées au webserver (séquentiel strict inchangé).
 *
 * @return bool true si un arrêt a été demandé
 */
function arretDemande(): bool
{
    global $fichier_arret_sauvegarde;
    return file_exists($fichier_arret_sauvegarde);
}

/**
 * Collecte les datapoints d'une cible préparée (2 requêtes par datapoint),
 * exporte son CSV et son snapshot JSON, et fait progresser la barre commune.
 *
 * Les réponses brutes sont accumulées en mémoire ; le CSV n'est écrit qu'à la
 * fin, une fois l'union de toutes les clés observées connue (en-tête complet
 * garanti).
 *
 * @param string $sessionId Le SessionId de la session courante (peut être renouvelé)
 * @param array $preparation La préparation de la cible (retour de preparerInventaireAppareil)
 * @param array $options Les options de la cible :
 *   - 'libelle'             : nom affiché dans la progression et le bilan (ex : 'PAC', 'Serveur OZW672')
 *   - 'avecCorrespondances' : true pour la PAC (BSB-LAN + notice), false pour le serveur
 *   - 'prefixeCsv'          : préfixe du nom du fichier CSV de sortie
 *   - 'cheminSnapshot'      : chemin du snapshot JSON des réponses brutes
 *   - 'horodatage'          : horodatage commun aux fichiers d'un même run (format 'Ymd_His')
 *   - 'offsetProgression'   : nombre de datapoints déjà traités pour les cibles précédentes
 *   - 'totalProgression'    : nombre total de datapoints du run (dénominateur de la barre)
 * @return array Résultats de la cible : 'bilan' (lignes), 'statistiques', 'nbDatapoints', 'cheminCsv'
 */
function collecterEtExporterInventaire(string &$sessionId, array $preparation, array $options): array
{
    global $repertoire_parametres, $delai_inter_requetes_ms;

    $avecCorrespondances = !empty($options['avecCorrespondances']);
    $offsetProgression = (int) ($options['offsetProgression'] ?? 0);
    $totalProgression = (int) ($options['totalProgression'] ?? 0);
    $inventaire = $preparation['inventaire'];

    // Chargement des tables de correspondance (PAC uniquement ; optionnelles :
    // en cas d'absence d'un fichier, les colonnes correspondantes restent vides)
    $correspondanceBsb = array();
    $noticeParLigne = array();
    if ($avecCorrespondances) {
        list($correspondanceBsb, $noticeParLigne) = chargerCorrespondances(__DIR__);

        // Trace DEBUG : tables de correspondance chargées pour la cible PAC
        journaliser('Correspondances chargées : ' . count($correspondanceBsb) . ' ligne(s) BSB-LAN, '
            . count($noticeParLigne) . ' paramètre(s) de notice', 'DEBUG');
    }

    $dateExport = date('d/m/Y H:i:s');
    $lignesCsv = array();        // une entrée par datapoint : colonnes allégées + correspondances
    $bruts = array();            // snapshot JSON : réponses brutes par datapoint
    $statistiques = array(
        'descLues'   => 0,
        'descEchecs' => 0,
        'readLues'   => 0,
        'readEchecs' => 0,
    );
    $nbLignesBsb = 0;       // datapoints avec une ligne BSB-LAN trouvée (PAC)
    $nbNoticeAppariees = 0; // datapoints également appariés à un paramètre de la notice (PAC)
    $interrompu = false;    // arrêt demandé depuis la page de progression (bouton « Arrêter »)

    foreach ($inventaire as $indice => $datapoint) {

        // Demande d'arrêt (bouton « Arrêter ») : la boucle s'arrête à la fin du
        // datapoint courant, le CSV partiel est exporté avec les lignes déjà lues
        if (arretDemande()) {
            $interrompu = true;
            break;
        }

        $lectures = lireDatapointOzw672($sessionId, (int) $datapoint['id']);
        $description = $lectures['desc'];
        $lecture = $lectures['read'];

        if ($description !== null) {
            $statistiques['descLues']++;
        } else {
            $statistiques['descEchecs']++;
        }
        if ($lecture !== null) {
            $statistiques['readLues']++;
        } else {
            $statistiques['readEchecs']++;
        }

        // --- Colonnes de la ligne : identification, valeur, correspondances éventuelles ---
        $desc = ($description !== null) ? $description : array();
        $read = ($lecture !== null) ? $lecture : array();
        $extrait = extraireValeurUnite($read, $desc);
        $valeur = $extrait['valeur'];
        $unite = $extrait['unite'];

        if ($avecCorrespondances) {
            $ligne = construireLignePac($datapoint, $desc, $valeur, $unite, $correspondanceBsb, $noticeParLigne, $nbLignesBsb, $nbNoticeAppariees);
        } else {
            $ligne = construireLigneServeur($datapoint, $desc, $valeur, $unite);
        }
        $lignesCsv[] = $ligne;

        // --- Snapshot JSON : réponses brutes (réexploitables sans re-interroger le webserver) ---
        $bruts[] = array(
            'ordre'       => $indice + 1,
            'id'          => $datapoint['id'],
            'adresse'     => $datapoint['adresse'],
            'dpSubKey'    => $datapoint['dpSubKey'],
            'writeAccess' => $datapoint['writeAccess'],
            'chemin'      => $datapoint['chemin'],
            'desc'        => $description,
            'read'        => $lecture,
        );

        // Mise à jour de la barre de progression commune (poussée immédiatement vers le navigateur)
        majProgressionFlux($offsetProgression + $indice + 1, $totalProgression);

        // Aucune trace DEBUG au niveau des datapoints : le journal reste au
        // niveau FICHIER au plus bas — les échecs éventuels sont agrégés dans les
        // statistiques journalisées à la fin de la cible, la valeur brute de chaque
        // lecture est conservée dans le snapshot JSON

        // Délai additionnel optionnel entre deux datapoints (0 par défaut : le séquentiel strict suffit)
        if ($delai_inter_requetes_ms > 0) {
            usleep($delai_inter_requetes_ms * 1000);
        }
    }

    // --- CSV : en-tête fixe selon la cible (réponses brutes complètes dans le snapshot JSON) ---
    if ($avecCorrespondances) {
        $enTete = array(
            'Ligne_BSB_LAN', 'Chemin_Menu', 'Nom_Long', 'Notice_Fonction', 'Notice_Niveau',
            'Unite', 'Valeur', 'Notice_Reglage_Base', 'Comparaison',
            'Max', 'Min', 'Adresse', 'Notice_Commentaire',
        );
    } else {
        $enTete = array(
            'Chemin_Menu', 'Nom_Long', 'Type', 'Unite', 'Valeur',
            'Min', 'Max', 'Adresse', 'Acces_Ecriture',
        );
    }

    $cheminCsv = $repertoire_parametres . $options['prefixeCsv'] . $options['horodatage'] . '.csv';
    ecrireCsvInventaire($cheminCsv, $enTete, $lignesCsv);

    // Snapshot JSON des réponses brutes (réexploitables sans re-interroger le webserver)
    file_put_contents($options['cheminSnapshot'], json_encode(array(
        'numeroSerie'        => $preparation['numeroSerie'],
        'nomArbre'           => $preparation['nomArbre'],
        'treeDate'           => $preparation['treeDate'],
        'treeTime'           => $preparation['treeTime'],
        'dateTelechargement' => $dateExport,
        'diagnostic'         => $preparation['diagnostic'],
        'datapoints'         => $bruts,
    ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    // --- Journalisation du détail de la cible : l'écran n'affiche
    // que le bilan résumé ($bilan ci-dessous), le détail reste dans le journal ---
    journaliser('=== ' . $options['libelle'] . ' : détail de l\'inventaire ===');
    journaliser('Arbre de menus : ' . (int) ($preparation['diagnostic']['noeudsVisites'] ?? 0) . ' noeud(s) visité(s), '
        . (int) ($preparation['diagnostic']['sousMenus'] ?? 0) . ' sous-menu(s), '
        . (int) ($preparation['diagnostic']['widgets'] ?? 0) . ' widget(s)');
    journaliser('Datapoints collectés (ordre de l\'arbre) : ' . count($lignesCsv));
    journaliser('datapoint_desc lus : ' . $statistiques['descLues'] . ' — échecs : ' . $statistiques['descEchecs']);
    journaliser('read_datapoint lus : ' . $statistiques['readLues'] . ' — échecs : ' . $statistiques['readEchecs']);
    if ($interrompu) {
        journaliser('Interruption demandée depuis la page de progression (bouton « Arrêter ») : '
            . count($lignesCsv) . ' datapoint(s) collecté(s) sur ' . count($inventaire)
            . ' — le CSV contient les lignes déjà lues');
    }
    if ($avecCorrespondances) {
        journaliser('Correspondance BSB-LAN (calcul par adresse) : ' . $nbLignesBsb . ' datapoint(s) avec ligne BSB-LAN, '
            . $nbNoticeAppariees . ' également apparié(s) à la notice');
    }
    journaliser('Colonnes du CSV : ' . count($enTete) . ' (CSV allégé ; réponses brutes complètes dans le snapshot JSON)');
    journaliser('Fichier CSV : ' . $cheminCsv);
    journaliser('Snapshot JSON : ' . $options['cheminSnapshot']);

    // --- Lignes de bilan de la cible (version allégée affichée à l'écran) ---
    $totalEchecs = $statistiques['descEchecs'] + $statistiques['readEchecs'];
    $bilan = array(
        '=== ' . $options['libelle'] . ' ===',
        'Datapoints collectés : ' . count($lignesCsv) . ' sur ' . count($inventaire)
            . ' — échecs de lecture : ' . $totalEchecs,
        'Fichier CSV : ' . $cheminCsv,
    );
    if ($interrompu) {
        $bilan[] = 'Interruption demandée : collection arrêtée à la fin du datapoint en cours.';
    }

    return array(
        'bilan'        => $bilan,
        'statistiques' => $statistiques,
        'nbDatapoints' => count($lignesCsv),
        'cheminCsv'    => $cheminCsv,
        'interrompu'   => $interrompu,
    );
}

// ============================ TABLES DE CORRESPONDANCE (PAC) ============================

/**
 * Normalise une adresse OZW pour la recherche dans la table de correspondance :
 * minuscules, préfixe "0x" retiré, zéros de tête retirés (0x50001 -> "50001").
 *
 * @param string $adresse L'adresse brute du datapoint (ex : "0x50001")
 * @return string La clé normalisée
 */
function normaliserAdresseOzw672(string $adresse): string
{
    $hex = strtolower(preg_replace('/^0x/i', '', trim($adresse)));
    $hex = ltrim($hex, '0');
    return ($hex === '') ? '0' : $hex;
}

/**
 * Charge les tables de correspondance (toutes deux optionnelles) :
 * - correspondance_adresses.json : adresse OZW -> ligne BSB-LAN, libellés, type
 *   (table distillée des tables BSB-LAN, versionnée dans le dépôt) ;
 * - alfea_extensa_parametres.json : notice de la PAC, indexée par numéro de ligne.
 * En cas d'absence d'un fichier, les colonnes correspondantes restent vides :
 * l'inventaire reste exploitable.
 *
 * @param string $repertoire Le répertoire contenant les fichiers JSON (celui du script)
 * @return array Tableau [correspondance (clé normalisée => entrée), notice (ligne => paramètre)]
 */
function chargerCorrespondances(string $repertoire): array
{
    $correspondance = array();
    $cheminCorrespondance = $repertoire . '/correspondance_adresses.json';
    // Lecture validée partagée : lireFichierJson() retourne null si
    // le fichier est absent ou corrompu, aucun décodage JSON réécrit ici
    $json = lireFichierJson($cheminCorrespondance);
    if (isset($json['adresses']) && is_array($json['adresses'])) {
        foreach ($json['adresses'] as $adresse => $entree) {
            $cle = normaliserAdresseOzw672((string) $adresse);
            if ($cle !== '') {
                $correspondance[$cle] = $entree;
            }
        }
    }

    $notice = array();
    $cheminNotice = $repertoire . '/alfea_extensa_parametres.json';
    // Lecture validée partagée : lireFichierJson()
    $json = lireFichierJson($cheminNotice);
    if (isset($json['parametres']) && is_array($json['parametres'])) {
        foreach ($json['parametres'] as $parametre) {
            if (isset($parametre['identifiant'])) {
                $notice[(string) $parametre['identifiant']] = $parametre;
            }
        }
    }

    return array($correspondance, $notice);
}

/**
 * Retourne la valeur numérique d'un champ si celui-ci est constitué d'un nombre
 * (éventuellement suivi d'une unité, ex : "21.5", "20 °C", "0,5", "50 %", "240s",
 * "100 °Cmin") ou d'une heure "hh:mm" (convertie en minutes, ex : "00:00" -> 0).
 *
 * Un texte contenant simplement un chiffre (ex : "Programme horaire 4",
 * "Système 2 tubes") n'est PAS considéré comme numérique : la comparaison
 * reste textuelle.
 *
 * @param string $valeur La valeur à analyser
 * @return float|null Le nombre trouvé, ou null si le champ n'est pas numérique
 */
function valeurNumerique(string $valeur): ?float
{
    $valeur = trim($valeur);
    if (preg_match('/^-?\d+(?:[.,]\d+)?\s*[°%A-Za-z]*$/u', $valeur, $m)) {
        if (preg_match('/-?\d+(?:[.,]\d+)?/', $m[0], $mNombre)) {
            return (float) str_replace(',', '.', $mNombre[0]);
        }
    }
    if (preg_match('/^(\d{1,2}):(\d{2})$/', $valeur, $mHeure)) {
        return (float) (((int) $mHeure[1]) * 60 + (int) $mHeure[2]);
    }
    return null;
}

/**
 * Compare la valeur courante au réglage de base de la notice.
 *
 * - si l'une des deux valeurs est vide (ou "--", "--.--", "--:--", "----") : "" (non comparable) ;
 * - réglages multi-lignes de la notice dont une ligne est "--" (ex : "--\n50 °C",
 *   paramètre à deux fonctions : mesure + consigne) : "" (non comparable) ;
 * - dates et programmes horaires (types DateTime / Scheduler) : "" (formats trop
 *   différents entre le serveur et la notice, comparaison non fiable) ;
 * - si les deux champs sont numériques (nombre seul ou avec unité, heure "hh:mm") :
 *   comparaison numérique ("OK" / "Différent") ;
 * - numérique d'un côté seulement (texte vs nombre, ex : "Pas de test" vs "0") :
 *   "" (non comparable) ;
 * - sinon : comparaison textuelle insensible à la casse et aux espaces.
 *
 * @param string $courante La valeur courante lue sur la PAC
 * @param string $defaut Le réglage de base issu de la notice
 * @param string $typeDesc Le type du datapoint (champ "Type" de datapoint_desc)
 * @return string "OK", "Différent" ou "" (non comparable)
 */
function comparerValeurs(string $courante, string $defaut, string $typeDesc = ''): string
{
    $courante = trim($courante);
    $defaut = trim($defaut);
    $nonRenseigne = array('----', '--', '--.--', '--:--');
    if ($courante === '' || $defaut === ''
        || in_array($courante, $nonRenseigne, true) || in_array($defaut, $nonRenseigne, true)) {
        return '';
    }
    foreach (preg_split('/\r?\n/', $courante . "\n" . $defaut) as $fragment) {
        if (in_array(trim($fragment), $nonRenseigne, true)) {
            return '';
        }
    }
    if (in_array($typeDesc, array('DateTime', 'Scheduler'), true)) {
        return '';
    }
    $nombreCourant = valeurNumerique($courante);
    $nombreDefaut = valeurNumerique($defaut);
    if ($nombreCourant !== null && $nombreDefaut !== null) {
        return (abs($nombreCourant - $nombreDefaut) < 0.001) ? 'OK' : 'Différent';
    }
    if ($nombreCourant !== null || $nombreDefaut !== null) {
        // Texte d'un côté, nombre de l'autre (ex : "Pas de test" vs "0") : non comparable
        return '';
    }
    return (strcasecmp(preg_replace('/\s+/', ' ', $courante), preg_replace('/\s+/', ' ', $defaut)) === 0) ? 'OK' : 'Différent';
}

?>
