<?php

/**
 * =====================================================================
 *  DateUtils.php - Fonctions partagées de calcul de dates
 *
 *  Regroupe les calculs de dates utilisés par plusieurs pages de
 *  l'application (règle du projet : une fonction utilisée à plusieurs
 *  endroits vit dans le répertoire Utils).
 *
 *  Fonctions disponibles :
 *  - dateHierSql()      : Date d'hier au format SQL « Y-m-d » (fuseau Paris)
 *  - dateFinDefautSql() : Date de fin PAR DÉFAUT des graphes (hier, plafonnée
 *                         à la dernière date disponible en base)
 * =====================================================================
 */

/**
 * Retourne la date d'HIER au format SQL « Y-m-d » (fuseau Europe/Paris).
 *
 * Les pages de paramétrage des graphes l'utilisent comme valeur
 * PAR DÉFAUT du champ « date de fin » : les relevés du jour étant incomplets
 * (le webserver envoie son CSV une fois par jour), l'analyse se fait jusqu'à
 * la veille. La valeur par défaut du champ « date de fin »
 * est dateFinDefautSql(), qui plafonne hier à la dernière date en base.
 *
 * @return string La date d'hier au format « Y-m-d » (exemple : « 2025-12-31 »)
 */
function dateHierSql(): string
{
    $hier = date_sub(new DateTime('now', new DateTimeZone('Europe/Paris')), new DateInterval('P1D'));
    return date_format($hier, 'Y-m-d');
}

/**
 * Retourne la date de fin PAR DÉFAUT des graphes « historique » et « loi d'eau »
 * au format SQL « Y-m-d » : hier (dateHierSql()), PLAFONNÉE à la dernière date
 * réellement disponible dans la base de données.
 *
 * Sans plafonnement, la valeur par défaut « hier » peut dépasser la dernière date
 * importée dès que la PAC n'envoyait plus ses relevés (arrêt estival, panne,
 * import interrompu) : la période par défaut demandait alors des jours sans
 * aucune donnée. La borne maxi est la date du dernier relevé lue par la
 * fonction partagée lireBornesDatesReleves() (DatabaseUtils.php) ; si elle
 * est inconnue (base inaccessible, null), la valeur par défaut reste hier.
 *
 * @param string|null $borne_maxi  Dernière date disponible en base (« Y-m-d »), ou null si inconnue
 * @return string                  La date de fin par défaut au format « Y-m-d »
 */
function dateFinDefautSql($borne_maxi = null): string
{
    $fin_defaut = dateHierSql();

    if ($borne_maxi !== null && $fin_defaut > $borne_maxi):
        $fin_defaut = $borne_maxi;
    endif;

    return $fin_defaut;
}

?>
