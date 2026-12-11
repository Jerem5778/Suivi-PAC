<?php

/**
 * =====================================================================
 *  ImapUtils.php - Utilitaires pour la gestion des connexions et opérations IMAP avec la boîte de réception (Gmail ou autre fournisseur)
 * 
 *  Ce fichier ne garde que les fonctions IMAP PARTAGÉES entre
 *  plusieurs fonctionnalités (page d'index, import des mails, pages de
 *  configuration) : connexion, recherche et comptage. Les fonctions propres
 *  au seul import des mails (tri des mails du webserver, déplacement vers
 *  un dossier/label, pièces jointes) vivent dans
 *  app/code/Import_BDD/Traitement_Mails_Import.php.
 *
 *  Ce fichier centralise toutes les fonctions liées à IMAP pour éviter la duplication
 *  de code entre les différents scripts de l'application.
 *
 *  Aucune fonction n'affiche de texte : l'import des mails s'exécute en flux
 *  d'événements JSON vers la page d'index, tout affichage polluerait ce flux.
 * 
 *  IMPORTANT : les messages sont identifiés par leur UID IMAP (identifiant unique
 *  et stable), jamais par leur numéro de séquence. Le numéro de séquence est une
 *  simple POSITION dans la boîte : il change dès qu'un message est supprimé (Gmail
 *  applique l'auto-expunge immédiatement) ou qu'un nouveau message arrive, ce qui
 *  provoquait l'erreur « Bad message number » en plein traitement.
 * 
 *  Fonctions disponibles :
 *  - referenceConnexionImap() : Référence de connexion IMAP construite depuis l'hôte et le port paramétrés
 *  - ouvrirConnexionImap() : Ouvre une connexion IMAP vers la boîte de réception paramétrée
 *  - fermerConnexionImap() : Ferme une connexion IMAP
 *  - chercherMailsSiemens() : Cherche les mails provenant du serveur Siemens
 *  - messageErreurImap() : Retourne le dernier message d'erreur IMAP (ou 'erreur inconnue')
 *  - compterMailsSiemens() : Compte les mails Siemens en attente
 * =====================================================================
 */

// Inclusions nécessaires : chargeur de configuration et
// journalisation des échecs IMAP — la validation des fichiers
// n'est utilisée que par l'import (Traitement_Mails_Import.php)
include_once __DIR__ . '/ConfigurationUtils.php';
include_once __DIR__ . '/JournalUtils.php';

/**
 * Retourne le dernier message d'erreur IMAP émis par l'extension imap,
 * ou un libellé par défaut si l'extension n'a rien relevé :
 * fonction partagée par toutes les traces d'échec IMAP de ce fichier, pour
 * ne jamais dupliquer le motif « imap_last_error() ?: ... ».
 *
 * @return string Le message d'erreur IMAP ou 'erreur inconnue'
 */
function messageErreurImap(): string
{
    $erreur = imap_last_error();
    return ($erreur !== false && $erreur !== '') ? $erreur : 'erreur inconnue';
}

/**
 * Construit la référence de connexion IMAP exigée par l'extension imap à
 * partir de l'hôte (paramètre SERVEUR_IMAP — ex : imap.gmail.com) et du port
 * (paramètre PORT_IMAP — ex : 993) : l'utilisateur de l'assistant et de la
 * page de réglages ne saisit JAMAIS les accolades, elles sont ajoutées ici.
 * Les overrides facultatifs servent aux
 * tests de connexion des pages de configuration, qui testent les valeurs
 * saisies avant de les enregistrer.
 *
 * Retourne '' si l'hôte n'est pas renseigné (configuration absente) : les
 * appelants bloquent l'action concernée avec un message explicite.
 *
 * @param string|null $hote Hôte IMAP à la place du paramètre (test), ou null
 * @param string|null $port Port IMAP à la place du paramètre (test), ou null
 * @return string La référence de connexion (ex : '{imap.gmail.com:993/imap/ssl}'), ou ''
 */
function referenceConnexionImap(?string $hote = null, ?string $port = null): string
{
    $hote = trim($hote ?? valeurConfiguration('parametre', 'SERVEUR_IMAP'));
    $port = trim($port ?? valeurConfiguration('parametre', 'PORT_IMAP'));

    if ($hote === '') {
        return '';
    }

    $reference = '{' . $hote;

    if ($port !== '') {
        $reference .= ':' . $port;
    }

    return $reference . '/imap/ssl}';
}

/**
 * Ouvre une connexion IMAP vers la boîte de réception paramétrée.
 *
 * En cas d'échec, le motif exact (imap_last_error()) est tracé dans le
 * journal au niveau ERREUR : les erreurs sont TOUJOURS
 * historisées, quel que soit le niveau de détails.
 * 
 * @param string|null $boite       La boîte IMAP à ouvrir (par défaut : INBOX du serveur SERVEUR_IMAP)
 * @param string|null $compte      Compte de la boîte à la place du secret COMPTE_MAIL (test de saisie), ou null
 * @param string|null $motDePasse   Mot de passe à la place du secret MOT_DE_PASSE_MAIL (test de saisie), ou null
 * @return resource|false Le flux IMAP ou false en cas d'échec
 */
function ouvrirConnexionImap(string $boite = null, ?string $compte = null, ?string $motDePasse = null)
{
    // Boîte par défaut : INBOX du serveur IMAP paramétré (paramètres SERVEUR_IMAP
    // et PORT_IMAP, chargeur de configuration ; les accolades de la
    // référence de connexion sont construites par referenceConnexionImap())
    if ($boite === null) {
        $referenceImap = referenceConnexionImap();

        if ($referenceImap === '') {
            journaliser('Connexion IMAP impossible : le paramètre SERVEUR_IMAP n\'est pas renseigné dans la configuration', 'ERREUR');
            return false;
        }

        $boite = $referenceImap . 'INBOX';
    }

    // Identifiants : ceux du test de connexion des pages de configuration si
    // fournis (valeurs saisies non encore enregistrées), sinon
    // les secrets de la configuration en cours
    $compte = $compte ?? valeurConfiguration('secret', 'COMPTE_MAIL');
    $motDePasse = $motDePasse ?? valeurConfiguration('secret', 'MOT_DE_PASSE_MAIL');

    $flux = imap_open($boite, $compte, $motDePasse);

    // Trace ERREUR : motif exact de l'échec de connexion — les erreurs
    // sont TOUJOURS historisées (identifiants refusés, serveur injoignable, SSL...)
    if ($flux === false) {
        journaliser('Connexion IMAP impossible vers « ' . $boite . ' » : '
            . (messageErreurImap()), 'ERREUR');
    }
    return $flux;
}

/**
 * Ferme une connexion IMAP.
 * 
 * @param resource $flux Le flux IMAP à fermer
 * @return void
 */
function fermerConnexionImap($flux): void
{
    if ($flux !== false && $flux !== null) {
        imap_close($flux);
    }
}

/**
 * Cherche les UID des messages provenant du web serveur Siemens.
 * Filtre sur l'objet (sujet) du mail : paramètre OBJET_FILTRE (configuration).
 * 
 * @param resource $flux Le flux IMAP
 * @return array Tableau des UID des messages
 */
function chercherMailsSiemens($flux): array
{
    $objetFiltre = valeurConfiguration('parametre', 'OBJET_FILTRE');
    $critere = 'SUBJECT "' . $objetFiltre . '"';
    $numeros = imap_search($flux, $critere, SE_UID);

    // Trace ERREUR : motif exact d'un échec de recherche (critère
    // refusé par le serveur, flux interrompu...) — les erreurs sont TOUJOURS
    // historisées ; une boîte simplement vide renvoie false sans erreur :
    // il n'y a alors rien à tracer
    if ($numeros === false && ($erreur = messageErreurImap()) !== 'erreur inconnue') {
        journaliser('Recherche IMAP en échec [SUBJECT « ' . $objetFiltre . ' »] : ' . $erreur, 'ERREUR');
    }
    return $numeros ?: [];
}



/**
 * Compte le nombre de mails provenant du web serveur Siemens.
 *
 * @return int Le nombre de mails trouvés, ou -1 si la CONNEXION est
 *              impossible (un échec de
 *              connexion et une boîte vide ne doivent pas se confondre —
 *              la page d'accueil en déduit l'état « Connexion IMAP »)
 */
function compterMailsSiemens(): int
{
    $flux = ouvrirConnexionImap();
    
    if ($flux === false) {
        return -1; // Connexion impossible : distingué d'une boîte vide (0 mail)
    }
    
    $numeros = chercherMailsSiemens($flux);
    fermerConnexionImap($flux);
    
    return count($numeros);
}





?>
