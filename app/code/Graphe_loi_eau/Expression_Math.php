<?php

/**
 * =====================================================================
 *  Expression_Math.php - Évaluation d'expressions mathématiques
 *
 *  Ce fichier ne concerne QUE la fonctionnalité loi d'eau
 *  (équation de la loi d'eau, Loi_Eau_Equation.php — unique consommateur),
 *  il vit donc dans son répertoire dédié (Graphe_loi_eau/) et non dans
 *  Utils/ — seules les fonctions partagées entre fonctionnalités y
 *  restent.
 *
 *  Ce fichier centralise l'évaluation d'une expression mathématique écrite
 *  en texte simple : « (consigne_ambiance - temperature_exterieure) / 20 ^ 0.75 ».
 *  L'expression est analysée par un petit analyseur syntaxique écrit sur
 *  mesure : aucun eval() n'est utilisé, seuls les nombres, les variables
 *  fournies et les opérateurs autorisés sont acceptés.
 *
 *  Fonctions disponibles :
 *  - obtenirEvaluateurExpressionMath() : Retourne un évaluateur réutilisable
 *    (expression découpée une seule fois, pour évaluer rapidement de nombreuses
 *    fois la même expression avec des valeurs différentes)
 *  - executerAutoTestExpressionMath() : Auto-test du moteur,
 *    exécuté automatiquement une seule fois par requête, résultat au journal
 * =====================================================================
 */

/**
 * Retourne l'évaluateur d'une expression mathématique, mis en cache : la
 * découpe de l'expression en jetons n'est faite qu'une seule fois, puis
 * l'évaluateur peut être appelé indéfiniment avec des valeurs différentes
 * (utile pour les optimisations qui évaluent la même expression des
 * milliers de fois).
 *
 * @param string $expression Expression mathématique en texte simple
 * @return AnalyseurExpressionMath Évaluateur de l'expression
 */
function obtenirEvaluateurExpressionMath($expression) {

      static $evaluateurs = array();

      if (!array_key_exists($expression, $evaluateurs)):
            $evaluateurs[$expression] = new AnalyseurExpressionMath($expression);
      endif;

      return $evaluateurs[$expression];
}


/**
 * Auto-test du moteur d'évaluation : vérifie une fois par requête
 * que l'analyseur respecte les priorités des opérateurs, reconnaisse
 * les variables et rejette proprement les expressions invalides.
 * Le test est silencieux : son résultat n'est journalisé
 * qu'en cas d'échec (ERREUR avec le détail des tests ratés) — un succès n'écrit
 * rien, ni à l'écran ni dans le journal.
 *
 * L'exécution automatique a lieu à l'inclusion de ce fichier (appel en bas
 * de page) ; les fichiers qui l'incluent chargent toujours
 * ConfigurationUtils.php (chargeur de configuration)
 * et JournalUtils.php AVANT, donc journaliser() est disponible et configurée.
 *
 * @return bool Vrai si tous les tests passent, faux sinon
 */
function executerAutoTestExpressionMath() {

      // Résultat mis en cache : l'auto-test n'est exécuté qu'une fois par requête
      static $deja_execute = false;
      static $resultat = null;

      if ($deja_execute):
            return $resultat;
      endif;
      $deja_execute = true;

      // Liste des échecs constatés (libellé du test => message)
      $echecs = array();

      /**
       * Vérifie qu'une expression donne le résultat attendu (comparaison à
       * tolérance près, les calculs étant faits en virgule flottante).
       *
       * @param string $expression  Expression mathématique testée
       * @param array  $variables   Variables fournies à l'évaluation
       * @param float  $attendu     Résultat attendu
       */
      $verifierCalcul = function ($expression, $variables, $attendu) use (&$echecs) {

            try {
                  $resultat = obtenirEvaluateurExpressionMath($expression)->evaluer($variables);
            } catch (Exception $e) {
                  $echecs[$expression] = "exception inattendue : " . $e->getMessage();
                  return;
            }

            if (abs($resultat - $attendu) >= 0.000001):
                  $echecs[$expression] = "attendu " . $attendu . ", obtenu " . $resultat;
            endif;
      };

      /**
       * Vérifie qu'une expression invalide est bien rejetée par une Exception.
       *
       * @param string $expression  Expression mathématique invalide
       * @param array  $variables   Variables éventuellement fournies
       */
      $verifierRejet = function ($expression, $variables = array()) use (&$echecs) {

            try {
                  obtenirEvaluateurExpressionMath($expression)->evaluer($variables);
            } catch (Exception $e) {
                  return;                        // Rejet attendu : test réussi
            }

            $echecs[$expression] = "l'expression aurait dû être rejetée";
      };

      // Priorités des opérateurs et syntaxe reconnue
      $verifierCalcul('2 + 3 * 4', array(), 14);
      $verifierCalcul('(2 + 3) * 4', array(), 20);
      $verifierCalcul('10 / 5 / 2', array(), 1);
      $verifierCalcul('2 ^ 3 ^ 2', array(), 512);          // Associativité à droite : 2^(3^2)
      $verifierCalcul('2 ** 3', array(), 8);               // Synonyme de ^
      $verifierCalcul('1.5 * 2', array(), 3);              // Séparateur décimal : le point
      $verifierCalcul('-3 + 10', array(), 7);              // Négation unaire
      $verifierCalcul('2 * -3', array(), -6);              // Négation unaire après un opérateur
      $verifierCalcul('-(2 + 3)', array(), -5);            // Négation devant des parenthèses

      // Variables et évaluateur mis en cache (le même évaluateur doit donner
      // un résultat différent à chaque appel avec de nouvelles variables)
      $verifierCalcul('a + b', array('a' => 2, 'b' => 3), 5);
      $evaluateur = obtenirEvaluateurExpressionMath('x + 1');
      if (abs($evaluateur->evaluer(array('x' => 1)) - 2) >= 0.000001):
            $echecs["x + 1 (1er appel, x = 1)"] = "le 1er appel attendait 2";
      endif;
      if (abs($evaluateur->evaluer(array('x' => 10)) - 11) >= 0.000001):
            $echecs["x + 1 (2e appel, x = 10)"] = "le 2e appel attendait 11";
      endif;

      // Équation complète de la loi d'eau : à la neutralité
      // (T° ext = consigne), le terme de chauffage s'annule
      $verifierCalcul('consigne_ambiance + translation + 20 * pente * ((consigne_ambiance - temperature_exterieure) / 20) ^ 0.75',
                      array('temperature_exterieure' => 20, 'consigne_ambiance' => 20,
                            'pente' => 1.2, 'translation' => 2.5), 22.5);

      // Rejet des expressions invalides
      $verifierRejet('');                                 // Expression vide
      $verifierRejet('2 &');                             // Caractère inconnu
      $verifierRejet('(2 + 3');                          // Parenthèse fermante manquante
      $verifierRejet('2 3');                             // Éléments en trop
      $verifierRejet('* 3');                             // Expression qui commence par un opérateur
      $verifierRejet('a + c', array('a' => 1));           // Variable non fournie

      // Bilan : 20 tests au total, journalisés uniquement en cas d'échec
      $resultat = (count($echecs) === 0);

      if (!$resultat && function_exists('journaliser')):
            journaliser("Auto-test du moteur d'expressions mathématiques : " . count($echecs) . " test(s) en échec — "
                        . implode(" ; ", array_map(function ($expression, $message) {
                                  return "« " . $expression . " » : " . $message;
                            }, array_keys($echecs), $echecs)), 'ERREUR');
      endif;

      return $resultat;
}

/**
 * Analyseur syntaxique d'expressions mathématiques : découpe l'expression en
 * jetons puis calcule le résultat en respectant les priorités des opérateurs.
 * Classe interne à cet utilitaire, sans effet de bord.
 */
class AnalyseurExpressionMath {

      /** @var array Liste des jetons de l'expression (type, valeur) */
      private $jetons;

      /** @var int Position du jeton en cours de lecture */
      private $position;

      /**
       * Découpe l'expression en jetons (une seule fois : l'analyseur est
       * ensuite réutilisable pour évaluer l'expression avec des valeurs
       * différentes).
       *
       * @param string $expression Expression mathématique en texte simple
       * @throws Exception Si un caractère n'appartient à aucun élément reconnu
       */
      public function __construct($expression) {

            $this->jetons = $this->tokeniser($expression);
            $this->position = 0;
      }

      /**
       * Découpe l'expression en jetons : nombres, variables et opérateurs.
       * Les espaces sont ignorés, « ** » est converti en puissance « ^ ».
       *
       * @param string $expression Expression à découper
       * @return array Liste des jetons (type, valeur)
       * @throws Exception Si un caractère n'appartient à aucun élément reconnu
       */
      private function tokeniser($expression) {

            $jetons = array();
            $longueur = strlen($expression);
            $index = 0;

            while ($index < $longueur):

                  $caractere = $expression[$index];

                  // Les espaces sont simplement ignorés
                  if (ctype_space($caractere)):
                        $index++;
                        continue;
                  endif;

                  // Nombre : suite de chiffres avec point décimal
                  if (ctype_digit($caractere) || $caractere === '.'):
                        $debut = $index;
                        while ($index < $longueur && (ctype_digit($expression[$index]) || $expression[$index] === '.')):
                              $index++;
                        endwhile;
                        $jetons[] = array('nombre', (float)substr($expression, $debut, $index - $debut));
                        continue;
                  endif;

                  // Variable : suite de lettres et de chiffres commençant par une lettre
                  if (ctype_alpha($caractere) || $caractere === '_'):
                        $debut = $index;
                        while ($index < $longueur && (ctype_alnum($expression[$index]) || $expression[$index] === '_')):
                              $index++;
                        endwhile;
                        $jetons[] = array('variable', substr($expression, $debut, $index - $debut));
                        continue;
                  endif;

                  // Puissance : « ** » est accepté comme synonyme de « ^ »
                  if ($caractere === '*' && $index + 1 < $longueur && $expression[$index + 1] === '*'):
                        $jetons[] = array('operateur', '^');
                        $index += 2;
                        continue;
                  endif;

                  // Opérateurs simples et parenthèses
                  if (strpos('+-*/^()', $caractere) !== false):
                        $jetons[] = array('operateur', $caractere);
                        $index++;
                        continue;
                  endif;

                  throw new Exception("Caractère non reconnu « " . $caractere . " » dans l'expression mathématique.");

            endwhile;

            return $jetons;
      }

      /**
       * Évalue l'expression complète avec les variables fournies et vérifie
       * qu'elle a été lue en entier. L'analyseur étant réutilisable, la
       * position de lecture est remise au début à chaque évaluation.
       *
       * @param array $variables Variables utilisables dans l'expression (nom => valeur)
       * @return float Résultat du calcul
       * @throws Exception Si l'expression est vide ou mal formée
       */
      public function evaluer($variables) {

            if (count($this->jetons) === 0):
                  throw new Exception("L'expression mathématique est vide.");
            endif;

            $this->variables = $variables;
            $this->position = 0;

            $resultat = $this->lireAddition();

            if ($this->position < count($this->jetons)):
                  throw new Exception("Expression mathématique mal formée : il reste des éléments après la fin du calcul.");
            endif;

            return $resultat;
      }

      /** @var array Variables de l'évaluation en cours (nom => valeur) */
      private $variables;

      /**
       * Lit une somme ou une différence : terme (+|- terme)*
       *
       * @return float Valeur de l'addition
       */
      private function lireAddition() {

            $valeur = $this->lireMultiplication();

            while ($this->operateurSuivant('+') || $this->operateurSuivant('-')):
                  $operateur = $this->jetons[$this->position][1];
                  $this->position++;
                  $terme = $this->lireMultiplication();
                  $valeur = ($operateur === '+') ? ($valeur + $terme) : ($valeur - $terme);
            endwhile;

            return $valeur;
      }

      /**
       * Lit un produit ou un quotient : facteur (*|/ facteur)*
       *
       * @return float Valeur de la multiplication
       */
      private function lireMultiplication() {

            $valeur = $this->lirePuissance();

            while ($this->operateurSuivant('*') || $this->operateurSuivant('/')):
                  $operateur = $this->jetons[$this->position][1];
                  $this->position++;
                  $facteur = $this->lirePuissance();
                  $valeur = ($operateur === '*') ? ($valeur * $facteur) : ($valeur / $facteur);
            endwhile;

            return $valeur;
      }

      /**
       * Lit une puissance : base ^ exposant (associative à droite :
       * 2 ^ 3 ^ 2 se lit 2 ^ (3 ^ 2))
       *
       * @return float Valeur de la puissance
       */
      private function lirePuissance() {

            $base = $this->lireElement();

            if ($this->operateurSuivant('^')):
                  $this->position++;
                  $exposant = $this->lirePuissance();
                  return pow($base, $exposant);
            endif;

            return $base;
      }

      /**
       * Lit un élément simple : négation unaire, nombre, variable
       * ou expression entre parenthèses.
       *
       * @return float Valeur de l'élément
       * @throws Exception Si l'élément est inconnu ou la variable non fournie
       */
      private function lireElement() {

            // Fin inattendue de l'expression
            if ($this->position >= count($this->jetons)):
                  throw new Exception("Expression mathématique incomplète : un nombre, une variable ou « ( » était attendu.");
            endif;

            $jeton = $this->jetons[$this->position];

            // Négation unaire : -élément
            if ($jeton[0] === 'operateur' && $jeton[1] === '-'):
                  $this->position++;
                  return -$this->lireElement();
            endif;

            // Expression entre parenthèses
            if ($jeton[0] === 'operateur' && $jeton[1] === '('):
                  $this->position++;
                  $valeur = $this->lireAddition();
                  if (!$this->operateurSuivant(')')):
                        throw new Exception("Parenthèse fermante manquante dans l'expression mathématique.");
                  endif;
                  $this->position++;
                  return $valeur;
            endif;

            // Nombre
            if ($jeton[0] === 'nombre'):
                  $this->position++;
                  return $jeton[1];
            endif;

            // Variable
            if ($jeton[0] === 'variable'):
                  $this->position++;
                  if (!array_key_exists($jeton[1], $this->variables)):
                        throw new Exception("Variable « " . $jeton[1] . " » inconnue dans l'expression mathématique.");
                  endif;
                  return $this->variables[$jeton[1]];
            endif;

            throw new Exception("Expression mathématique mal formée : un nombre, une variable ou « ( » était attendu.");
      }

      /**
       * Indique si le jeton en cours est l'opérateur demandé.
       *
       * @param string $operateur Opérateur recherché (+, -, *, /, ^, ( ou ))
       * @return bool Vrai si le jeton en cours correspond à l'opérateur
       */
      private function operateurSuivant($operateur) {

            return $this->position < count($this->jetons)
                  && $this->jetons[$this->position][0] === 'operateur'
                  && $this->jetons[$this->position][1] === $operateur;
      }

}

// Exécution automatique de l'auto-test : une seule fois par
// requête, au chargement de ce fichier — le résultat est journalisé
// uniquement en cas d'échec (ERREUR), jamais affiché à l'écran
executerAutoTestExpressionMath();

?>
