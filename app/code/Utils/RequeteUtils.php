<?php

/**
 * =====================================================================
 *  RequeteUtils.php - Lecture des données envoyées par le navigateur
 *
 *  Le pattern « isset($_POST[...]) ? ... : valeur par défaut » est
 *  centralisé ici, avec ses variantes (trim ou non, cast entier ou
 *  chaîne, tableau attendu). Conformément à la règle du projet (« une
 *  fonction ne doit jamais être écrite deux fois »), la lecture d'un
 *  paramètre POST vit ici.
 *
 *  Règles communes :
 *  - valeur par défaut retournée TELLE QUELLE si le paramètre est
 *    absent de la requête (jamais de notice PHP) ;
 *  - types contrôlés côté serveur ('chaine', 'entier', 'tableau') :
 *    la valeur reçue est toujours castée avant d'être retournée, un
 *    paramètre attendu comme tableau mais reçu autrement retombe sur
 *    la valeur par défaut (aucune saisie ne peut détourner le type).
 *
 *  Fonctions disponibles :
 *  - valeurPost() : Valeur d'un paramètre POST (avec type et défaut)
 * =====================================================================
 */

/**
 * Retourne la valeur d'un paramètre POST, castée selon le type attendu,
 * ou la valeur par défaut si le paramètre est absent de la requête ou
 * ne respecte pas le type attendu.
 *
 * Types gérés :
 * - 'chaine'  : chaîne trimée (espaces de saisie retirés) ;
 * - 'entier'  : entier (cast (int)) ;
 * - 'tableau' : tableau (une valeur non tabulaire retombe sur le défaut).
 *
 * @param string $nom    Nom du paramètre dans $_POST
 * @param mixed  $defaut Valeur retournée si le paramètre est absent ou
 *                       de type inattendu
 * @param string $type   Type attendu : 'chaine' (défaut), 'entier' ou 'tableau'
 * @return mixed La valeur castée, ou le défaut
 */
function valeurPost(string $nom, $defaut = null, string $type = 'chaine')
{
    if (!isset($_POST[$nom])) {
        return $defaut;
    }

    $valeur = $_POST[$nom];

    if ($type === 'entier') {
        return (int) $valeur;
    }

    if ($type === 'tableau') {
        return is_array($valeur) ? $valeur : $defaut;
    }

    return trim((string) $valeur);
}

?>
