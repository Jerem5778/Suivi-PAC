<?php

/**
 * =====================================================================
 *  Traitement_Mails_Import.php - Traitement des mails du webserver (import)
 *
 *  Ces fonctions ne servent qu'à l'IMPORT des mails
 *  (Importation_csv_dans_repertoire.php, unique consommateur).
 *  Aucune fonction n'est
 *  dupliquée : les briques partagées (connexion, erreurs IMAP, journal,
 *  validation des fichiers) restent dans Utils/ et sont incluses ici.
 *
 *  Aucune fonction n'affiche de texte : l'import des mails s'exécute en
 *  flux d'événements JSON vers la page d'index.
 *
 *  IMPORTANT : les messages sont identifiés par leur UID IMAP (identifiant
 *  unique et stable), jamais par leur numéro de séquence (voir ImapUtils.php).
 *
 *  Fonctions disponibles :
 *  - adresseExpediteur()       : Extrait l'adresse d'expédition (en-tête From) d'un mail
 *  - mailDuWebserver()         : Vérifie qu'un mail provient bien du webserver Siemens
 *  - garantirLabel()           : Vérifie et crée le dossier/label de tri si nécessaire
 *  - deplacerVersLabel()       : Déplace un mail vers un dossier/label (ou la corbeille)
 *  - nomPieceJointe()          : Récupère le nom d'une pièce jointe
 *  - enregistrerPiecesJointes(): Enregistre les pièces jointes CSV d'un mail
 * =====================================================================
 */

// Inclusions nécessaires : fonctions IMAP partagées (connexion, référence,
// erreurs), chargeur de configuration, validation
// des fichiers et journalisation des échecs
include_once __DIR__ . '/../Utils/ImapUtils.php';
include_once __DIR__ . '/../Utils/ConfigurationUtils.php';
include_once __DIR__ . '/../Utils/ValidationFichiers.php';
include_once __DIR__ . '/../Utils/JournalUtils.php';

/**
 * Extrait l'adresse d'expédition (en-tête From) d'un message.
 * 
 * Utilisée par mailDuWebserver() : la recherche IMAP se fait sur une sous-chaîne du
 * sujet, donc une réponse ou un transfert humain (« RE: … », « TR: … ») peut matcher.
 * 
 * @param resource $flux Le flux IMAP
 * @param int $numero Le UID du message
 * @return string|null L'adresse en minuscules, ou null si introuvable
 */
function adresseExpediteur($flux, int $numero): ?string
{
    $entetes = imap_fetchheader($flux, $numero, FT_UID);
    if ($entetes === false) {
        return null;
    }
    // Dépliage des en-têtes repliés (une valeur coupée sur plusieurs lignes reprend avec un espace)
    $entetesDeplies = preg_replace('/\r?\n[ \t]+/', ' ', $entetes);
    if (preg_match('/^From:.*?<?([a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,})>?/im', $entetesDeplies, $correspondances)) {
        return strtolower($correspondances[1]);
    }
    return null;
}

/**
 * Vérifie qu'un message provient bien du webserver Siemens.
 * 
 * Si l'adresse d'expédition du webserver est renseignée (paramètre
 * EXPEDITEUR_ADRESSE de la configuration), elle est comparée à l'en-tête From du mail : les mails qui
 * reprennent le sujet sans venir du webserver (réponses, transferts) sont ignorés et
 * laissés en place. Si l'adresse n'est pas renseignée, le contrôle est désactivé.
 * 
 * @param resource $flux Le flux IMAP
 * @param int $numero Le UID du message
 * @return bool True si le mail provient du webserver (ou si le contrôle est désactivé)
 */
function mailDuWebserver($flux, int $numero): bool
{
    if (valeurConfigurationRenseignee('parametre', 'EXPEDITEUR_ADRESSE')) {
        $adresse = adresseExpediteur($flux, $numero);
        return $adresse !== null && $adresse === strtolower(trim(valeurConfiguration('parametre', 'EXPEDITEUR_ADRESSE')));
    }
    return true;
}

/**
 * Vérifie que le dossier/label existe et le crée si besoin (tous fournisseurs IMAP :
 * chez Gmail, les labels sont exposés comme des dossiers IMAP).
 * 
 * @param resource $flux Le flux IMAP
 * @param string $labelName Le nom du dossier/label
 * @return string Le nom du dossier/label
 */
function garantirLabel($flux, string $labelName): string
{
    $labelEncoded = imap_utf7_encode($labelName);
    
    // Vérifions d'abord si le dossier/label existe déjà (tous fournisseurs : chez Gmail,
    // les labels sont exposés comme des dossiers IMAP — la recherche par nom les couvre)
    $serveurImap = referenceConnexionImap();
    $boites = imap_listmailbox($flux, $serveurImap, '*');
    if ($boites !== false) {
        foreach ($boites as $boite) {
            $boite = trim($boite);
            // Le dossier/label peut apparaître sous différentes formes selon le fournisseur
            if (strpos($boite, $labelName) !== false || strpos($boite, $labelEncoded) !== false) {
                return $labelName;
            }
        }
    }
    
    // Création du dossier/label sur le serveur paramétré (SERVEUR_IMAP)
    if (!imap_createmailbox($flux, $serveurImap . $labelName)) {
        $error = imap_last_error();
        
        // Si le dossier existe déjà (erreur courante)
        if ($error && (strpos($error, 'ALREADYEXISTS') !== false || strpos($error, 'Duplicate') !== false)) {
            return $labelName;
        }
        
        throw new Exception('Impossible de créer le dossier/label ' . $labelName . ' : ' . ($error ?: 'Erreur IMAP'));
    }
    return $labelName;
}

/**
 * Déplace le message (identifié par son UID) vers le label spécifié.
 * Astuce IMAP classique : on copie le message dans la "boîte" du label
 * puis on le marque comme supprimé de la boîte de réception.
 * 
 * @param resource $flux Le flux IMAP
 * @param string $labelName Le nom du dossier/label
 * @param int $numero Le UID du message
 * @return bool True si le déplacement a réussi, false sinon
 */
function deplacerVersLabel($flux, string $labelName, int $numero): bool
{
    // imap_mail_copy attend le nom du dossier/label (relatif à la connexion courante)
    $ok = imap_mail_copy($flux, (string) $numero, $labelName, CP_UID);
    if ($ok) {
        imap_delete($flux, $numero, FT_UID); // retire de la boîte de réception
    } else {
        // Trace ERREUR : motif exact de l'échec du déplacement — les
        // erreurs sont TOUJOURS historisées (label inexistant, UID déjà supprimé...)
        journaliser('Déplacement IMAP en échec [UID ' . $numero . ' vers « ' . $labelName
            . ' »] : ' . (messageErreurImap()), 'ERREUR');
    }
    return $ok;
}

/**
 * Récupère le nom de fichier d'une pièce jointe.
 * Gère les configurations les plus courantes envoyées par les web serveurs.
 * 
 * @param object $partie La partie du message contenant la pièce jointe
 * @return string|null Le nom du fichier ou null si non trouvé
 */
function nomPieceJointe($partie): ?string
{
    if (!empty($partie->dparameters)) {
        foreach ($partie->dparameters as $p) {
            if (strcasecmp($p->attribute, 'filename') === 0) {
                return imap_utf8($p->value);
            }
        }
    }
    if (!empty($partie->parameters)) {
        foreach ($partie->parameters as $p) {
            if (strcasecmp($p->attribute, 'name') === 0) {
                return imap_utf8($p->value);
            }
        }
    }
    return null;
}

/**
 * Enregistre les pièces jointes .csv d'un message (identifié par son UID) dans un répertoire.
 * Renvoie la liste des fichiers écrits.
 * 
 * Cette fonction inclut :
 * - La validation des noms de fichiers (via validerNomFichier)
 * - La génération de noms uniques en cas de doublons (via genererNomFichierUnique)
 * - L'ignorance des fichiers non-CSV
 * 
 * @param resource $flux Le flux IMAP
 * @param int $numero Le UID du message
 * @param string $repertoire Le répertoire de destination
 * @return array Liste des chemins des fichiers enregistrés
 */
function enregistrerPiecesJointes($flux, int $numero, string $repertoire): array
{
    $structure = imap_fetchstructure($flux, $numero, FT_UID);
    $fichiers = [];

    // Trace ERREUR : motif exact d'un échec de lecture de la structure —
    // les erreurs sont TOUJOURS historisées (UID disparu, flux interrompu...),
    // à distinguer d'un mail réellement sans pièce jointe
    if ($structure === false) {
        journaliser('Lecture de la structure du mail en échec [UID ' . $numero . '] : '
            . (messageErreurImap()), 'ERREUR');
        return $fichiers;
    }

    if (!isset($structure->parts)) {
        return $fichiers; // message sans pièce jointe
    }
    
    foreach ($structure->parts as $i => $partie) {
        $nom = nomPieceJointe($partie);
        if ($nom === null || !preg_match('/\.csv$/i', $nom)) {
            continue; // on ignore tout sauf les .csv
        }
        
        $contenu = imap_fetchbody($flux, $numero, $i + 1, FT_UID);

        // Trace ERREUR : motif exact de l'échec de récupération du corps
        // de la pièce jointe — les erreurs sont TOUJOURS historisées (UID disparu...)
        if ($contenu === false) {
            journaliser('Récupération de la pièce jointe « ' . $nom . ' » en échec [UID '
                . $numero . '] : ' . (messageErreurImap()), 'ERREUR');
            continue;
        }

        // Les pièces jointes sont généralement encodées en base64
        if ($partie->encoding == ENCBASE64) {
            $contenu = base64_decode($contenu);
        } elseif ($partie->encoding == ENCQUOTEDPRINTABLE) {
            $contenu = quoted_printable_decode($contenu);
        }
        
        // Vérification du nom de fichier
        if (!validerNomFichier($nom)) {
            continue;
        }
        
        // Génération d'un nom unique si le fichier existe déjà (en vérifiant le contenu)
        $nomUnique = genererNomFichierUnique($repertoire, $nom, $contenu);
        
        $destination = $repertoire . $nomUnique;
        $ecrit = file_put_contents($destination, $contenu);

        // Trace ERREUR : motif d'un échec d'écriture disque — les erreurs
        // sont TOUJOURS historisées (répertoire inaccessible, disque plein...) ; le
        // fichier n'est pas comptabilisé comme enregistré, l'appelant verra la
        // pièce jointe manquante dans sa liste
        if ($ecrit === false) {
            journaliser('Enregistrement de la pièce jointe en échec sur le disque : '
                . $destination, 'ERREUR');
            continue;
        }
        $fichiers[] = $destination;
    }
    return $fichiers;
}

?>
