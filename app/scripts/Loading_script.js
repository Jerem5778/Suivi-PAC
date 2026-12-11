/**
 * =====================================================================
 *  Loading_script.js - Gestion de l'animation de chargement
 *
 *  Ce script JavaScript gère l'affichage de l'animation de chargement lors de
 *  l'envoi des formulaires. Il permet de masquer les formulaires et d'afficher
 *  une animation personnalisée avec un texte descriptif.
 *
 *  Fonctionnalités :
 *  - Masquage des formulaires lors de l'envoi
 *  - Affichage d'un texte personnalisé selon l'action en cours
 *  - Affichage d'une animation de chargement CSS
 *  - Opérations longues en flux d'événements (sauvegarde des paramètres,
 *    importation des mails) : le formulaire est envoyé en AJAX et
 *    la page reste affichée, le serveur répond par un flux d'événements JSON
 *    consommé au fil de l'eau — barre de progression, bouton « Arrêter »
 *    (sauvegarde uniquement) et bilan final insérés directement dans la div
 *    « Animation_chargement » puis « Resultat_operation »
 *  - Bouton CONTEXTUEL à la fin du bilan de chaque opération :
 *    « Revenir aux formulaires » sur la page d'accueil (réaffichage des
 *    formulaires, comme le fait pageshow) et « Retour à la page de sauvegarde »
 *    sur la page Sauvegarde des paramètres — chaque page renseigne
 *    window.Libelle_Retour_Bilan AVANT d'inclure ce script ; y compris en cas
 *    d'arrêt forcé du flux (fin de la requête sans événement final, ou erreur
 *    réseau) : Signaler_Fin_Flux affiche alors un bilan d'interruption avec le
 *    même bouton
 *  - Réinitialisation de l'état lors du retour à la page
 * =====================================================================
 */

// -----------------------------------------------------------------------------------------------------------------------
//                         Script exécuté lors de l'appui sur un bouton "submit" d'un formulaire                          
// -----------------------------------------------------------------------------------------------------------------------

// Ce script permet de:
//      - Cacher la div qui regroupe tous les formulaires de la page HTML "Formulaire".
//      - Afficher la div qui regroupe le texte et l'animation de chargement de la page HTML "Formulaire".
// Il est appelé par l'appui sur un bouton de formulaire 



// Libellé du bouton de retour du bilan : CONTEXTUEL, chaque page
// le renseigne AVANT d'inclure ce script — page d'accueil : « Revenir aux
// formulaires » ; page Sauvegarde des paramètres : « Retour à la page de
// sauvegarde ». Valeur par défaut : libellé de l'accueil.
window.Libelle_Retour_Bilan = window.Libelle_Retour_Bilan || "Revenir aux formulaires";

/**
 * Réaffiche les formulaires et masque l'animation et le bilan : appelé au
 * (re)affichage de la page (pageshow) et par le bouton CONTEXTUEL du bilan —
 * le bilan pointe vers les formulaires de la page courante, quelle qu'elle soit.
 *
 * @returns {void}
 */
function Revenir_Formulaires() {
    document.getElementById("Formulaires").style.display = "block";
    let Contenu_Page = document.querySelector(".Contenu_Page");
    if (Contenu_Page) {
        Contenu_Page.style.display = "";
    }
    document.getElementById("Animation_chargement").style.display = "none";
    document.getElementById("Resultat_operation").style.display = "none";
}

// À chaque affichage de la page (y compris retour via le bouton "précédent"),
// on repart d'un état propre : formulaires visibles, animation et bilan cachés.
window.addEventListener('pageshow', function () {
    Revenir_Formulaires();
});


/**
 * Affiche l'animation de chargement avec un texte personnalisé
 * 
 * @param {number} Texte_a_ecrire - Code de l'action en cours (1=import, 2=graphe historique, 3=loi d'eau, 4=sauvegarde des paramètres (PAC et/ou serveur))
 * @returns {void}
 */
function Show_Animation(Texte_a_ecrire) {
    // Hide forms
    let Formulaires = document.getElementById("Formulaires");
    Formulaires.style.display = "none";

    // Masque AUSSI le conteneur de la page : ses marges internes
    // (.Contenu_Page, padding de la charte) comptent dans la hauteur totale
    // même une fois les formulaires masqués — sinon la page dépasse l'écran
    // et une barre de défilement apparaît
    let Contenu_Page = document.querySelector(".Contenu_Page");
    if (Contenu_Page) {
        Contenu_Page.style.display = "none";
    }
    
    // Write text into the div shown during loading animation
    let Chargement_Texte = document.getElementById("Chargement_Texte");
        
    // Sélection du texte à afficher selon l'action en cours
    switch (Texte_a_ecrire){
            case 1 : 
                Chargement_Texte.innerHTML = "Importation des données dans la base de données";
                break;
            case 2 : 
                Chargement_Texte.innerHTML = "Génération du graphe historique en cours";
                break;
            case 3 : 
                Chargement_Texte.innerHTML = "Génération de la droite de la loi d'eau en cours";
                break;                        
            case 4 : 
                // Texte adapté au type de sauvegarde sélectionné dans la page d'index
                var cibleSauvegarde = 'PAC';
                var selectionTypeSauvegarde = document.querySelector('input[name="type_sauvegarde"]:checked');
                if (selectionTypeSauvegarde) {
                    cibleSauvegarde = selectionTypeSauvegarde.value;
                }
                if (cibleSauvegarde === 'Serveur') {
                    Chargement_Texte.innerHTML = "Sauvegarde des paramètres du serveur en cours";
                } else if (cibleSauvegarde === 'Les_2') {
                    Chargement_Texte.innerHTML = "Sauvegarde des paramètres de la PAC et du serveur en cours";
                } else {
                    Chargement_Texte.innerHTML = "Sauvegarde des paramètres de la PAC en cours";
                }
                break;                        
        }
    
    // Show Loading animation
    let Animation_chargement = document.getElementById("Animation_chargement");

    // Hauteur EXACTE de la zone : hauteur de la
    // fenêtre moins la hauteur RÉELLE de l'en-tête commun mesurée ici — une
    // estimation CSS à hauteur fixe laisserait la page dépasser l'écran
    // dès que l'en-tête s'enroule sur deux lignes. L'événement resize suit la fenêtre.
    let entete = document.querySelector(".Entete");
    let hauteurEntete = entete ? entete.offsetHeight : 0;
    majHauteurAnimation(Animation_chargement, hauteurEntete);
    Animation_chargement.style.display = "flex";
}

/**
 * Ajuste la hauteur de la zone d'animation à la hauteur de la fenêtre moins
 * celle de l'en-tête (les deux sont mesurées, aucune estimation) : la page
 * ne dépasse jamais l'écran, aucune barre de défilement n'apparaît.
 *
 * @param {HTMLElement} zone - La div Animation_chargement
 * @param {number} hauteurEntete - Hauteur mesurée de l'en-tête commun (px)
 * @returns {void}
 */
function majHauteurAnimation(zone, hauteurEntete) {
    zone.style.height = Math.max(200, (window.innerHeight - hauteurEntete - 20)) + "px";
    zone.style.minHeight = "0";
}

// La hauteur suit les redimensionnements de la fenêtre pendant une opération
window.addEventListener("resize", function () {
    let zone = document.getElementById("Animation_chargement");
    let entete = document.querySelector(".Entete");
    if (zone && entete && zone.style.display !== "" && zone.style.display !== "none") {
        majHauteurAnimation(zone, entete ? entete.offsetHeight : 0);
    }
});

// -----------------------------------------------------------------------------------------------------------------------
//          Flux d'événements commun aux opérations longues : sauvegarde des paramètres et
//          importation des mails/fichiers. Le formulaire est envoyé en AJAX et la page d'index reste affichée.
//          Le serveur (Sauvegarde_Complete.php, Importation.php) répond par un flux d'événements JSON
//          (une ligne par mise à jour), consommé au fur et à mesure : texte de phase, barre de progression,
//          bouton « Arrêter » (sauvegarde uniquement), bilan final.
// -----------------------------------------------------------------------------------------------------------------------

// Unité affichée dans le texte de progression (renseignée par l'événement "barre" :
// "datapoint(s)" pour la sauvegarde, "mail(s)" / "fichier(s)" pour l'import)
var Unite_Progression = "élément(s)";


/**
 * Envoie un formulaire en AJAX et installe la consommation du flux d'événements.
 * Appelé par les onsubmit des formulaires d'opération longue : renvoie TOUJOURS
 * false (la page ne change jamais).
 *
 * @param {HTMLFormElement} formulaire - Le formulaire à envoyer en AJAX
 * @param {boolean} avecArret - true si l'opération peut être interrompue (bouton « Arrêter » affiché)
 * @returns {boolean} false (la navigation est annulée)
 */
function Demarrer_Flux(formulaire, avecArret) {
    // État initial : barre et bilan cachés, bouton « Arrêter » selon l'opération
    document.getElementById("zone_arret").style.display = avecArret ? "block" : "none";
    if (avecArret) {
        let bouton = document.getElementById("bouton_arret");
        bouton.disabled = false;
        bouton.innerHTML = "Arrêter";
    }
    document.getElementById("zone_progression").style.display = "none";
    document.getElementById("Resultat_operation").style.display = "none";

    // Envoi du formulaire en AJAX : le flux d'événements est consommé au fur et à mesure
    let donnees = new FormData(formulaire);
    let requete = new XMLHttpRequest();
    requete.open("POST", formulaire.action, true);
    requete.setRequestHeader("X-Requested-With", "XMLHttpRequest");
    // Position de lecture dans le flux (dernier octet déjà traité), propre à cette requête :
    // les événements arrivent par paquets, chaque ligne complète est traitée dès sa réception
    requete.positionFlux = 0;
    // Passe à true à la réception de l'événement final ('fin' ou 'erreur') :
    // permet de détecter un arrêt forcé du flux à la fin de la requête
    requete.fluxTermine = false;
    requete.onprogress = function () { Traiter_Flux(requete); };
    requete.onload = function () { Traiter_Flux(requete); Signaler_Fin_Flux(requete); };
    requete.onerror = function () { Signaler_Fin_Flux(requete); };
    requete.send(donnees);

    return false;
}


/**
 * Lance la sauvegarde des paramètres (formulaire envoyé en AJAX, bouton « Arrêter » actif).
 * Appelé par le onsubmit du formulaire de sauvegarde : renvoie TOUJOURS false.
 *
 * @param {HTMLFormElement} formulaire - Le formulaire de sauvegarde (action = Sauvegarde_Complete.php)
 * @returns {boolean} false (la navigation est annulée)
 */
function Demarrer_Sauvegarde(formulaire) {
    // Animation de la page d'index (texte adapté à la cible) : elle reste affichée
    Show_Animation(4);
    return Demarrer_Flux(formulaire, true);
}


/**
 * Lance l'importation des données (mails puis fichiers CSV) : même mécanisme
 * que la sauvegarde (formulaire envoyé en AJAX, flux d'événements, barre de progression),
 * mais sans bouton « Arrêter » (l'import n'est pas interruptible).
 * Appelé par le onsubmit du formulaire d'import : renvoie TOUJOURS false.
 *
 * @param {HTMLFormElement} formulaire - Le formulaire d'import (action = Importation.php)
 * @returns {boolean} false (la navigation est annulée)
 */
function Demarrer_Import(formulaire) {
    Show_Animation(1);
    return Demarrer_Flux(formulaire, false);
}


/**
 * Traite les nouvelles lignes complètes du flux (une ligne = un événement JSON).
 *
 * @param {XMLHttpRequest} requete - La requête en cours (sa position de lecture est portée par requete.positionFlux)
 * @returns {void}
 */
function Traiter_Flux(requete) {
    let texte = requete.responseText;
    let position;
    while ((position = texte.indexOf("\n", requete.positionFlux)) !== -1) {
        let ligne = texte.substring(requete.positionFlux, position);
        requete.positionFlux = position + 1;
        ligne = ligne.trim();
        // Ligne de remplissage (force le premier envoi réseau) : ignorée
        if (ligne === "" || ligne.indexOf("//") === 0) {
            continue;
        }
        let evenement;
        try {
            evenement = JSON.parse(ligne);
        } catch (erreur) {
            continue;
        }
        Traiter_Evenement(evenement, requete);
    }
}


/**
 * Applique un événement du flux à la page : phase, barre, progression, bilan.
 *
 * @param {Object} evenement - L'événement reçu (champ "type" : demarrage, phase, barre, progression, fin, erreur)
 * @param {XMLHttpRequest} requete - La requête en cours : son état fluxTermine passe à true sur l'événement final
 * @returns {void}
 */
function Traiter_Evenement(evenement, requete) {
    switch (evenement.type) {
        case "demarrage":
        case "phase":
            document.getElementById("Chargement_Texte").innerHTML = evenement.texte;
            break;
        case "barre":
            Unite_Progression = evenement.unite || "élément(s)";
            document.getElementById("zone_progression").style.display = "block";
            Maj_Progression(0, evenement.total);
            break;
        case "progression":
            Maj_Progression(evenement.fait, evenement.total);
            break;
        case "fin":
        case "erreur":
            requete.fluxTermine = true;
            Afficher_Bilan(evenement);
            break;
    }
}


/**
 * Signale la fin de la requête : si aucun événement final
 * ('fin' ou 'erreur') n'a été reçu, le flux s'est arrêté de façon forcée
 * (arrêt brutal du script serveur ou coupure de la connexion) — affiche
 * alors un bilan d'interruption avec le bouton « Retour au menu ».
 * Appelé par onload (après traitement des dernières lignes reçues) et onerror.
 *
 * @param {XMLHttpRequest} requete - La requête terminée (son état fluxTermine est porté par la requête)
 * @returns {void}
 */
function Signaler_Fin_Flux(requete) {
    if (requete.fluxTermine) {
        return;
    }
    requete.fluxTermine = true;
    Afficher_Bilan({
        type: "erreur",
        titre: "Opération interrompue",
        lignes: [],
        erreurs: ["Le flux de l'opération s'est arrêté avant son terme (arrêt forcé du serveur ou coupure de la connexion) : le bilan final n'a pas été reçu."]
    });
}


/**
 * Met à jour la barre de progression et son texte (fait / total, pourcentage).
 *
 * @param {number} fait - Le nombre d'éléments déjà traités
 * @param {number} total - Le nombre total d'éléments à traiter
 * @returns {void}
 */
function Maj_Progression(fait, total) {
    let pourcentage = (total > 0) ? Math.round(fait * 100 / total) : 0;
    document.getElementById("barre_progression").style.width = pourcentage + "%";
    document.getElementById("texte_progression").innerHTML = fait + " / " + total + " " + Unite_Progression + " (" + pourcentage + " %)";
}


/**
 * Demande l'arrêt de l'inventaire (sauvegarde uniquement) : le fichier de demande est créé
 * par Arret_Inventaire.php, le serveur s'arrête à la fin de l'opération en cours et termine
 * le flux par le bilan.
 *
 * @returns {void}
 */
function Demander_Arret() {
    let bouton = document.getElementById("bouton_arret");
    bouton.disabled = true;
    bouton.innerHTML = "Arrêt demandé...";
    let requete = new XMLHttpRequest();
    requete.open("POST", "/app/code/Sauvegarde_Parametres/Arret_Inventaire.php", true);
    requete.send();
}


/**
 * Affiche le bilan de l'opération (titre, erreurs, lignes) à la place de
 * l'animation, suivi du bouton de retour CONTEXTUEL vers les formulaires de
 * la page courante.
 *
 * @param {Object} evenement - L'événement final (champs : titre, lignes, erreurs)
 * @returns {void}
 */
function Afficher_Bilan(evenement) {
    document.getElementById("Animation_chargement").style.display = "none";

    let html = "<h1> " + evenement.titre + " </h1>";
    let erreurs = evenement.erreurs || [];
    for (let i = 0; i < erreurs.length; i++) {
        html += "<p> &#10060; " + erreurs[i] + " </p>";
    }
    html += "<ul>";
    let lignes = evenement.lignes || [];
    for (let i = 0; i < lignes.length; i++) {
        html += "<li> " + lignes[i] + " </li>";
    }
    html += "</ul>";
    // Bouton de retour CONTEXTUEL : réaffiche les formulaires de
    // la page courante (aucune navigation), libellé fourni par la page via
    // window.Libelle_Retour_Bilan — composants de la charte (Global_style.css).
    // Sur la page d'accueil (seule page avec .Infos_Import), le
    // bouton recharge la page comme l'onglet « Accueil » pour que les
    // compteurs soient recalculés côté serveur ; le choix du onclick se fait
    // ici, à la génération du bouton (jamais dans pageshow, sinon boucle
    // infinie de rechargement)
    let onclickBouton = document.querySelector(".Infos_Import")
        ? "window.location.reload(); return false;"
        : "Revenir_Formulaires(); return false;";
    html += '<p> <a class="Bouton Bouton_Principal" href="#" onclick="' + onclickBouton + '">' + window.Libelle_Retour_Bilan + '</a> </p>';

    let resultat = document.getElementById("Resultat_operation");
    resultat.innerHTML = html;
    resultat.style.display = "block";
}
