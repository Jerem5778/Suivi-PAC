<?php
// La page des filtres loi d'eau ne doit JAMAIS être servie depuis le cache du
// navigateur : une page en cache masquerait le changement de recette
// active ou l'évolution des filtres — mêmes en-têtes que index.php
include_once __DIR__ . '/../Utils/CacheUtils.php';
envoyerEntetesNoCache();
?>
<!DOCTYPE html>

<?php

/**
 * =====================================================================
 *  Filtres_Loi_Eau.php - Page dédiée de composition des filtres du graphe loi d'eau
 *
 *  Les filtres du nuage de points du graphe loi d'eau sont paramétrables.
 *  L'utilisateur les compose librement sur CETTE page (une ligne par filtre :
 *  case à cocher pour l'activer, puis valeurs à cocher ou bornes à saisir)
 *  et les réutilise via des RECETTES :
 *  - Charger        : ouvre une recette existante dans le formulaire
 *  - Enregistrer    : écrase la recette sélectionnée avec le contenu actuel
 *                     du formulaire (et change son nom si le champ
 *                     « Nouveau nom » est rempli)
 *  - Enregistrer sous + active : écrit le formulaire dans une NOUVELLE
 *                     recette et la désigne comme recette ACTIVE
 *                     (l'identifiant de fichier est généré côté serveur,
 *                     jamais dérivé d'une saisie)
 *  - Dupliquer      : copie une recette existante sous un nouveau nom
 *  - Supprimer      : efface une recette enregistrée
 *  - Activer        : désigne la recette sélectionnée comme recette ACTIVE
 *                     (pointeur recette_active.json lu par le graphe —
 *                     aucun filtre ne transite dans les formulaires) : elle
 *                     est systématiquement utilisée à l'ouverture de
 *                     l'application, jusqu'à ce que l'utilisateur en
 *                     choisisse une autre
 *
 *  Aucune recette « standard » n'est enregistrée sur le disque : les valeurs
 *  par défaut (créneau 0 h - 6 h,
 *  compresseur 1 allumé, ECS sans charge active ni charge résistance
 *  électrique, ambiance réelle 21,5 °C, départ < 40 °C) sont DÉFINIES DANS LE
 *  CODE (recetteStandardDefaut(), Recettes_Loi_Eau.php) et s'affichent dans le
 *  formulaire comme point de départ, ou par repli quand aucune recette
 *  n'existe dans le répertoire ou que le répertoire n'existe pas.
 *
 *  Les listes de valeurs (Etat_PAC, Etat_ECS, résistances) sont en DUR
 *  (definirValeursListeesLoiEau(), Recettes_Loi_Eau.php) : la page
 *  n'interroge pas la base et reste instantanée.
 *
 *  Toute action et toute erreur de cette page est historisée dans le
 *  journal de l'application (JournalUtils.php).
 * =====================================================================
 */

        // Anti-cache des feuilles de style : suffixe ?v= basé sur le filemtime
        include_once __DIR__ . '/../Utils/CacheUtils.php';
        $Version_styles = versionCacheFichiers(array(
            __DIR__ . '/../../styles/Global_style.css',
            __DIR__ . '/../../styles/Filtres_Loi_Eau_style.css',
        ));

        // Variables MySQL (noms des champs), journal et utilitaires des recettes
        include_once __DIR__ . '/../Variables/Variables_Donnees.php';
        include_once __DIR__ . '/../Utils/JournalUtils.php';
        include_once __DIR__ . '/Recettes_Loi_Eau.php';  // (inclut JsonUtils.php : identifiants de fichier partagés)
        include_once __DIR__ . '/../Utils/NavigationUtils.php';

        // Description centralisée des 11 filtres paramétrables (hors période)
        $Filtres_definis = definirFiltresLoiEau();

        // Recettes existantes et recette ACTIVE (lecture validée) : c'est
        // celle-ci qui est systématiquement utilisée à l'ouverture de
        // l'application (page index et graphe loi d'eau)
        $Recettes = lireIndexRecettes();
        $Recette_active = lireRecetteActive();

        $Message = '';
        $Classe_message = 'Info';

        // ------------------------------------------------ TRAITEMENT DES ACTIONS ------------------------------------------------

        // Journal non configuré : aucune action n'est possible.
        // Répertoire des recettes non configuré : AUCUNE recette ne peut être
        // créée, modifiée, sauvegardée ni activée — aucun répertoire n'est
        // créé implicitement, les filtres par défaut du code restent utilisables
        // (valeurs par défaut)
        $Journal_Non_Configure = !journalConfigure();
        $Recettes_Non_Configurees = !recettesConfigurees();

        if (!$Journal_Non_Configure && !$Recettes_Non_Configurees && $_SERVER['REQUEST_METHOD'] === 'POST'):

              // Filtres envoyés par le formulaire : une clé par filtre de la liste
              // blanche, valeurs reçues sous forme de tableau_filtres[clé][champ]
              // (lecture partagée valeurPost())
              include_once __DIR__ . '/../Utils/RequeteUtils.php';
              $filtres_recus = valeurPost('filtres', array(), 'tableau');
              $action = valeurPost('action', '');
              $id_selection = valeurPost('recette', '');
              $nom_saisi = valeurPost('nom_recette', '');

              switch ($action):

                    // Ouvre une recette existante dans le formulaire : aucune écriture
                    case 'charger':
                          if ($id_selection === ''):
                                // Pas de sélection : le formulaire repart du repli du code
                                $Message = 'Aucune recette sélectionnée : affichage des filtres par défaut du code.';
                                break;
                          endif;
                          $recette_ouverte = lireRecette($id_selection);
                          if ($recette_ouverte !== null):
                                $Message = 'Recette « ' . htmlspecialchars($recette_ouverte['nom']) . ' » ouverte dans le formulaire.';
                          else:
                                $Message = 'Recette introuvable.';
                                $Classe_message = 'Alerte';
                          endif;
                          break;

                    // Écrase la recette sélectionnée avec le contenu actuel du
                    // formulaire (les filtres du formulaire sont validés comme une
                    // recette lue ; le nom change si le champ est rempli)
                    case 'enregistrer':
                          if ($id_selection === '' || lireRecette($id_selection) === null):
                                $Message = 'Sélectionnez une recette à modifier (les filtres par d\u00e9faut du code ne sont pas une recette enregistrée).';
                                $Classe_message = 'Alerte';
                                break;
                          endif;
                          $recette_formulaire = validerRecette(array('nom' => ($nom_saisi !== '' ? $nom_saisi : lireRecette($id_selection)['nom']), 'filtres' => $filtres_recus), 'formulaire');
                          if (enregistrerRecette($id_selection, $recette_formulaire)):
                                journaliser('Recette loi d\'eau « ' . $recette_formulaire['nom'] . ' » modifiée (' . $id_selection . ')');
                                $Message = 'Recette « ' . htmlspecialchars($recette_formulaire['nom']) . ' » enregistrée.';
                          else:
                                $Message = 'Échec de l\'enregistrement (consultez le journal).';
                                $Classe_message = 'Alerte';
                          endif;
                          break;

                    // Écrit le formulaire dans une nouvelle recette et la désigne
                    // comme recette active
                    case 'enregistrer_sous':
                          if ($nom_saisi === ''):
                                $Message = 'Saisissez un nom de recette pour « Enregistrer sous ».';
                                $Classe_message = 'Alerte';
                                break;
                          endif;
                          // Validation serveur du contenu du formulaire (mêmes règles que la lecture)
                          $recette_formulaire = validerRecette(array('nom' => $nom_saisi, 'filtres' => $filtres_recus), 'formulaire');
                          $recette_formulaire['nom'] = $nom_saisi;
                          $nouvel_id = genererIdentifiantFichier('recette_');   // Identifiant généré côté serveur (fonction partagée, jamais dérivé d'une saisie)
                          if (enregistrerRecette($nouvel_id, $recette_formulaire)):
                                definirRecetteActive($nouvel_id);
                                journaliser('Recette loi d\'eau « ' . $nom_saisi . ' » enregistrée (' . $nouvel_id . ') et activée');
                                $Message = 'Recette « ' . htmlspecialchars($nom_saisi) . ' » enregistrée et activée : elle sera utilisée à chaque ouverture de l\'application.';
                                $id_selection = $nouvel_id;
                          else:
                                $Message = 'Échec de l\'enregistrement de la recette (consultez le journal).';
                                $Classe_message = 'Alerte';
                          endif;
                          break;

                    // Copie la recette sélectionnée (données serveur) sous un nouveau
                    // nom, et la désigne comme recette active
                    case 'dupliquer':
                          $recette_source = lireRecette($id_selection);
                          if ($recette_source === null):
                                $Message = 'Recette à dupliquer introuvable.';
                                $Classe_message = 'Alerte';
                                break;
                          endif;
                          $nom_copie = trim($nom_saisi !== '' ? $nom_saisi : $recette_source['nom'] . ' (copie)');
                          $nouvel_id = genererIdentifiantFichier('recette_');   // Identifiant généré côté serveur (fonction partagée, jamais dérivé d'une saisie)
                          $recette_source['nom'] = $nom_copie;
                          if (enregistrerRecette($nouvel_id, $recette_source)):
                                definirRecetteActive($nouvel_id);
                                journaliser('Recette loi d\'eau « ' . $nom_copie . ' » créée par duplication de ' . $id_selection . ' et activée');
                                $Message = 'Recette « ' . htmlspecialchars($nom_copie) . ' » créée et activée : elle sera utilisée à chaque ouverture de l\'application.';
                                $id_selection = $nouvel_id;
                          else:
                                $Message = 'Échec de la duplication de la recette (consultez le journal).';
                                $Classe_message = 'Alerte';
                          endif;
                          break;

                    // Supprime la recette enregistrée sélectionnée
                    case 'supprimer':
                          if (supprimerRecette($id_selection)):
                                $Message = 'Recette supprimée.';
                                $id_selection = $Recette_active['id'];
                          else:
                                $Message = 'Échec de la suppression (sélectionnez une recette enregistrée, consultez le journal).';
                                $Classe_message = 'Alerte';
                          endif;
                          break;

                    // Désigne la recette sélectionnée comme recette ACTIVE
                    // (pointeur uniquement) : ce sera elle qui s'ouvrira
                    case 'activer':
                          if ($id_selection === ''):
                                $Message = 'Sélectionnez une recette à activer (les filtres par défaut du code s\'appliquent déjà quand aucune recette n\'est active).';
                                $Classe_message = 'Alerte';
                                break;
                          endif;
                          if (definirRecetteActive($id_selection)):
                                journaliser('Recette loi d\'eau activée : ' . $id_selection);
                                $Message = 'Recette activée : elle sera utilisée à chaque ouverture de l\'application.';
                          else:
                                $Message = 'Échec de l\'activation (consultez le journal).';
                                $Classe_message = 'Alerte';
                          endif;
                          break;

                    default:
                          $Message = 'Action inconnue.';
                          $Classe_message = 'Alerte';

              endswitch;

              // Relecture après action : l'affichage reflète toujours l'état réel des fichiers
              $Recettes = lireIndexRecettes();
              $Recette_active = lireRecetteActive();

        endif;

        // Attribut HTML désactivant tous les boutons d'action de la page : journal
        // non configuré ou répertoire des recettes non configuré
        // (aucune recette ne peut être créée, modifiée, sauvegardée
        // ni activée dans ce cas, aucun répertoire implicite)
        $Attribut_Blocage = ($Journal_Non_Configure || $Recettes_Non_Configurees) ? ' disabled="disabled"' : '';

        // ------------------------------------------------ RECETTE OUVERTE DANS LE FORMULAIRE ------------------------------------------------

        // Recette affichée dans le formulaire : celle qui vient d'être ouverte /
        // traitée, sinon la recette ACTIVE — ou le REPLI DU CODE (identifiant
        // vide) quand aucune recette n'est active : l'utilisateur repart alors
        // des filtres par défaut définis dans le code
        $id_affiche = $id_selection ?? '';
        if ($id_affiche === '' || !array_key_exists($id_affiche, $Recettes)):
              $id_affiche = $Recette_active['id'];
        endif;

        // Identifiant vide = repli du code ; sinon la recette enregistrée lue
        // et validée (lui-même repli du code si la lecture échoue)
        $Recette_affichee = recetteStandardDefaut();
        if ($id_affiche !== ''):
              $recette_lue = lireRecette($id_affiche);
              if ($recette_lue !== null):
                    $Recette_affichee = $recette_lue;
              else:
                    $id_affiche = '';
              endif;
        endif;

        // ---------------------------------------- VALEURS DES LISTES (EN DUR) ----------------------------------------

        // Valeurs proposées pour les filtres de type liste : listées EN DUR dans
        // definirValeursListeesLoiEau() (Recettes_Loi_Eau.php, fonction partagée)
        // — la page n'interroge PAS la base à
        // chaque chargement : aucun comptage d'occurrences, aucune
        // requête, la page s'affiche instantanément
        $Valeurs_listes = definirValeursListeesLoiEau();
?>

<html>

    <head>

        <title>Filtres graphe loi d'eau</title>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8">

        <link rel="stylesheet" href="/app/styles/Global_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />

        <!-- Styles de la page dédiée des filtres loi d'eau -->
        <link rel="stylesheet" href="/app/styles/Filtres_Loi_Eau_style.css<?php echo $Version_styles ?>" type="text/css" media="screen" />

        <!-- Thème sombre / clair appliqué dès le chargement de la page -->
        <?php echo baliseScriptTheme() ?>

    </head>

    <body>

        <!-- En-tête commun : marque PAC, onglets (onglet Loi d'eau actif),
             thème -->
        <?php echo enteteCommun('Loi d\'eau') ?>

        <div class="Contenu_Page">

        <h1>Filtres du graphe « Loi d'eau »</h1>

        <!-- Retour vers la page de paramétrage de la loi d'eau :
             les filtres se règlent depuis leur page de configuration -->
        <p> <a class="Bouton" href="/app/code/Graphe_loi_eau/Page_Parametrage.php">Retour au paramétrage de la loi d'eau</a> </p>

<?php   if ($Journal_Non_Configure): ?>

        <p class="Blocage_Journal"><?php echo messageJournalNonConfigure() ?></p>

<?php   endif; ?>

<?php   if ($Recettes_Non_Configurees): ?>

        <!-- Message bloquant : stockage des données non renseigné (paramètre
             REPERTOIRE_DONNEES : les recettes vivent dans son
             sous-répertoire Recettes) — aucune création, modification, sauvegarde ni
             activation de recette n'est possible, aucun répertoire n'est créé implicitement -->
        <p class="Blocage_Journal">Le répertoire de stockage des données n'est pas renseigné : les recettes de filtres du graphe loi d'eau y sont rangées (chargeur de configuration ConfigurationUtils.php). Le graphe loi d'eau fonctionne avec les filtres par défaut définis dans le code.</p>

<?php   endif; ?>

<?php   if ($Message !== ''): ?>

        <p class="Affiche <?php echo $Classe_message ?>"><?php echo $Message ?></p>

<?php   endif; ?>

        <p class="Resume_Recette_Active"><strong>Recette active (utilisée à l'ouverture) :</strong> <?php echo htmlspecialchars($Recette_active['recette']['nom']) ?></p>

        <form action="/app/code/Graphe_loi_eau/Filtres_Loi_Eau.php" method="post">

                <h2>Gestion des recettes</h2>

                <p>Recette :
                    <select name="recette" id="recette">
<?php           if (empty($Recettes) || !array_key_exists($id_affiche, $Recettes)): ?>n                        <option value="" selected="selected">— aucune recette : filtres par défaut du code —</option>
<?php           endif; ?>
<?php           foreach ($Recettes as $id_recette => $nom_recette): ?>
                        <option value="<?php echo htmlspecialchars($id_recette) ?>"<?php echo ($id_recette === $id_affiche ? ' selected="selected"' : '') ?>><?php echo htmlspecialchars($nom_recette) . ($id_recette === $Recette_active['id'] ? ' — active' : '') ?></option>
<?php           endforeach; ?>
                    </select>
                </p>

                <p>Nouveau nom (optionnel : renomme pour « Enregistrer », nomme pour « Enregistrer sous » / « Dupliquer ») :
                    <input type="text" name="nom_recette" id="nom_recette" maxlength="60" />
                </p>

                <p>
                    <button type="submit" name="action" value="charger"<?php echo $Attribut_Blocage ?>>Charger</button>
                    <button type="submit" name="action" value="enregistrer"<?php echo $Attribut_Blocage ?>>Enregistrer</button>
                    <button type="submit" name="action" value="activer"<?php echo $Attribut_Blocage ?>>Activer (recette utilisée à l'ouverture)</button>
                    <button type="submit" name="action" value="dupliquer"<?php echo $Attribut_Blocage ?>>Dupliquer</button>
                    <button type="submit" name="action" value="supprimer" class="Bouton_Danger"<?php echo $Attribut_Blocage ?>>Supprimer</button>
                    <button type="submit" name="action" value="enregistrer_sous" class="Bouton_Principal"<?php echo $Attribut_Blocage ?>>Enregistrer sous + active</button>
                </p>

                <h2>Filtres du nuage de points</h2>

                <!-- Aide AU-DESSUS du tableau, sur toute la largeur -->
                <div class="Conteneur_Filtres">

                <div class="Aide_Filtres">
                        <h3>Aide</h3>
                        <ul>
                                <li>Cocher la case « Actif » d'une ligne applique le filtre correspondant au nuage de points.</li>
                                <li>Créneau horaire : heures de début et de fin.</li>
                                <li>Jours de la semaine : jours à cocher (le mode décide si le nuage garde uniquement les relevés des jours cochés ou les écarte).</li>
                                <li>Températures et modulation : bornes mini / maxi, laissées vides pour ne pas borner.</li>
                                <li>États : valeurs à cocher.</li>
                                <li>La colonne « Mode » décide si le nuage garde uniquement les relevés des valeurs cochées ou au contraire les écarte.</li>
                        </ul>
                </div>

                <table class="Table_Filtres">

                        <tr>
                                <th>Actif</th>
                                <th>Filtre</th>
                                <th>Mode</th>
                                <th>Paramètres</th>
                        </tr>

<?php   foreach ($Filtres_definis as $cle_filtre => $definition):

              // Valeurs du filtre dans la recette ouverte
              $filtre_courant = $Recette_affichee['filtres'][$cle_filtre];
              $est_actif = !empty($filtre_courant['actif']);
?>

                        <tr>

                                <td class="Case_Actif"><input type="checkbox" name="filtres[<?php echo $cle_filtre ?>][actif]" value="1"<?php echo ($est_actif ? ' checked="checked"' : '') ?> /></td>
                                <td><?php echo htmlspecialchars($definition['libelle']) ?></td>
                                <td class="Case_Mode">
<?php           if ($definition['type'] === 'liste' || $definition['type'] === 'jours'): ?>
                                        <span class="Mode_Liste">
                                                <label><input type="radio" name="filtres[<?php echo $cle_filtre ?>][mode]" value="inclus"<?php echo (($filtre_courant['mode'] ?? 'exclus') === 'inclus' ? ' checked="checked"' : '') ?> /> inclus</label>
                                                <label><input type="radio" name="filtres[<?php echo $cle_filtre ?>][mode]" value="exclus"<?php echo (($filtre_courant['mode'] ?? 'exclus') !== 'inclus' ? ' checked="checked"' : '') ?> /> exclu</label>
                                        </span>
<?php           endif; ?>
                                </td>
                                <td>

<?php           switch ($definition['type']):

                    case 'horaire':
                          // Créneau horaire : heures de début et de fin incluses
                          $heures = array();
                          for ($heure = 0; $heure <= 23; $heure++):
                                $heures[] = $heure;
                          endfor;
?>
                                        de
                                        <select name="filtres[<?php echo $cle_filtre ?>][heure_debut]">
<?php                   foreach ($heures as $heure): ?>
                                                <option value="<?php echo $heure ?>"<?php echo ((int) ($filtre_courant['heure_debut'] ?? 0) === $heure ? ' selected="selected"' : '') ?>><?php echo $heure ?> h</option>
<?php                   endforeach; ?>
                                        </select>
                                        à
                                        <select name="filtres[<?php echo $cle_filtre ?>][heure_fin]">
<?php                   foreach ($heures as $heure): ?>
                                                <option value="<?php echo $heure ?>"<?php echo ((int) ($filtre_courant['heure_fin'] ?? 6) === $heure ? ' selected="selected"' : '') ?>><?php echo $heure ?> h</option>
<?php                   endforeach; ?>
                                        </select>
<?php
                          break;

                    case 'bornes':
                          // Bornes numériques : champ vide = pas de borne de ce côté
?>
                                        mini
                                        <input type="number" step="0.1" name="filtres[<?php echo $cle_filtre ?>][mini]" value="<?php echo (($filtre_courant['mini'] ?? null) !== null ? htmlspecialchars((string) $filtre_courant['mini']) : '') ?>" /> <?php echo htmlspecialchars($definition['unite'] ?? '') ?>
                                        &nbsp;&nbsp; maxi
                                        <input type="number" step="0.1" name="filtres[<?php echo $cle_filtre ?>][maxi]" value="<?php echo (($filtre_courant['maxi'] ?? null) !== null ? htmlspecialchars((string) $filtre_courant['maxi']) : '') ?>" /> <?php echo htmlspecialchars($definition['unite'] ?? '') ?>
                                        <span class="Precision">(champ vide = pas de borne)</span>
<?php
                          break;

                    case 'liste':
                          // Valeurs en dur (definirValeursListeesLoiEau(), Recettes_Loi_Eau.php) ;
                          // le mode inclus / exclu est saisi dans la colonne Mode
?>
<?php                   if (empty($Valeurs_listes[$cle_filtre])): ?>
                                        <span class="Precision">— aucune valeur définie —</span>
<?php                   else: ?>
                                        <span class="Valeurs_Liste">
<?php                           foreach ($Valeurs_listes[$cle_filtre] as $valeur_sql => $libelle_valeur):
                                      // Les clés numériques du tableau des valeurs
                                      // (états des résistances « 0 » / « 50 ») sont des ENTIERS côté
                                      // PHP, mais des CHAÎNES dans la recette — normalisation en
                                      // chaîne pour que la comparaison stricte réussisse
                                      $cochee = in_array((string) $valeur_sql, $filtre_courant['valeurs'] ?? array(), true);
?>
                                                <label><input type="checkbox" name="filtres[<?php echo $cle_filtre ?>][valeurs][]" value="<?php echo htmlspecialchars($valeur_sql) ?>"<?php echo ($cochee ? ' checked="checked"' : '') ?> /> <?php echo htmlspecialchars($libelle_valeur) ?></label>
<?php                           endforeach; ?>
                                        </span>
<?php                   endif;
                          break;

                    case 'jours':
                          // Jours de la semaine : un jour = une case à
                          // cocher, le mode inclus / exclus est saisi dans la
                          // colonne Mode (libellés partagés
                          // definirJoursSemaineLoiEau(), Recettes_Loi_Eau.php)
?>
                                        <span class="Valeurs_Liste">
<?php                           foreach (definirJoursSemaineLoiEau() as $numero_jour => $libelle_jour):
                                      $jour_coche = in_array($numero_jour, array_map('intval', $filtre_courant['valeurs'] ?? array()), true);
?>
                                                <label><input type="checkbox" name="filtres[<?php echo $cle_filtre ?>][valeurs][]" value="<?php echo $numero_jour ?>"<?php echo ($jour_coche ? ' checked="checked"' : '') ?> /> <?php echo htmlspecialchars($libelle_jour) ?></label>
<?php                           endforeach; ?>
                                        </span>
<?php
                          break;

              endswitch; ?>

                                </td>

                        </tr>

<?php   endforeach; ?>

                </table>

                </div>

        </form>

        </div>

    </body>

</html>
