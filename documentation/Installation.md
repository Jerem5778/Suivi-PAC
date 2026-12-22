# Installation de l'application PAC

Ce guide décrit l'installation complète, de zéro. Chaque étape est détaillée : aucune connaissance de PHP ou de MySQL n'est nécessaire.

L'exemple est donné pour **Windows avec WampServer**. Sous Linux ou Mac, les mêmes étapes s'appliquent avec Apache, PHP et MySQL (seuls les emplacements des fichiers de configuration changent).

---

## Versions compatibles

L'application est compatible avec :

- **WampServer** : version 3.2.6 ou supérieure
- **Apache** : version 2.4.x (compatible également avec 2.2 via les directives de compatibilité)
- **PHP** : version 7.4 ou supérieure (testé avec 8.3)
- **MySQL** : version 5.7 ou supérieure (testé avec 8.0)

---

## 1. Ce qu'il vous faut

- Un PC sous Windows, avec 4 Go de RAM et 500 Mo d'espace disque libres
- [WampServer](https://www.wampserver.com/) version 3.2.6 ou supérieure (comprend Apache, PHP et MySQL)
- Une pompe à chaleur Atlantic Alféa Extensa (ou toute PAC équipée d'une carte Siemens RVS21, chauffage sur un seul circuit)
- Un webserver Siemens OZW672 connecté à cette PAC sur le réseau local
- Une adresse mail recevant les relevés du webserver (Gmail ou tout fournisseur avec accès IMAP)

---

## 2. Installer WampServer

1. Télécharger et installer WampServer, puis le lancer.
2. Vérifier que l'icône de la barre des tâches est **verte** : Apache, PHP et MySQL sont démarrés.

---

## 3. Activer les extensions et réglages PHP

1. Cliquer sur l'icône WampServer → **PHP** → **php.ini**.
2. Vérifier que ces lignes existent, sans `;` devant :
   ```ini
   extension=imap
   extension=mysqli
   extension=mbstring
   extension=openssl
   ```
3. Ajouter (ou décommenter) l'option d'import des CSV :
   ```ini
   [mysqli]
   mysqli.allow_local_infile = 1
   ```
4. Enregistrer le fichier, puis redémarrer les services WampServer.

---

## 4. Autoriser le chargement local MySQL

1. Ouvrir le fichier `my.ini` de MySQL : `C:\wamp64\bin\mysql\mysqlX.Y.Z\my.ini`.
2. Dans la section `[mysqld]`, ajouter :
   ```ini
   local_infile = 1
   ```
3. Redémarrer MySQL (icône WampServer → MySQL → Redémarrer le service).

---

## 5. Récupérer l'application

Dans une invite de commandes :

```bash
cd C:/wamp64/www
git clone https://github.com/Jerem5778/PAC.git
```

Sans Git : télécharger le ZIP du dépôt et décompresser son contenu dans `C:\wamp64\www\PAC`.

---

## 6. Configurer Apache

1. Ouvrir `C:\wamp64\bin\apache\apache2.4.XX\conf\extra\httpd-vhosts.conf`.
2. Ajouter ce bloc (en gardant le VirtualHost `localhost` existant) :
   ```apache
   <VirtualHost *:80>
       ServerName pac
       DocumentRoot "C:/wamp64/www/PAC"

       <Directory "C:/wamp64/www/PAC">
           Options Indexes FollowSymLinks
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
   > **Note** : le blocage de l'accès aux dossiers `private/` et `documentation/`
   > est géré par le fichier `.htaccess` à la racine du projet (règles de
   > réécriture `[F]`). Aucune directive supplémentaire n'est nécessaire dans
   > Apache. Les dossiers `app/code/Utils/` et `app/code/Variables/` sont
   > également protégés par leurs propres `.htaccess`.
3. Ouvrir `C:\Windows\System32\drivers\etc\hosts` en administrateur et ajouter la ligne :
   ```
   127.0.0.1   pac
   ```
4. Redémarrer Apache.

L'application est alors accessible à l'adresse **http://pac/public/**.

---

## 7. Créer la base de données

Ouvrir phpMyAdmin (icône WampServer → phpMyAdmin ; par défaut, utilisateur `root` sans mot de passe), ouvrir l'onglet **SQL** et exécuter le script suivant, en remplaçant `votre_mot_de_passe` par un mot de passe de votre choix (notez-le : l'assistant vous le demandera) :

```sql
CREATE DATABASE IF NOT EXISTS tendancespac
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE tendancespac;

CREATE TABLE IF NOT EXISTS donnees (
    Jour DATETIME NOT NULL,
    Consigne_ambiante_confort DECIMAL(5,2) NULL,
    Consigne_ambiante_reduite DECIMAL(5,2) NULL,
    Consigne_ambiante_horsgel DECIMAL(5,2) NULL,
    Consigne_nominale_ECS DECIMAL(5,2) NULL,
    Consigne_reduite_ECS DECIMAL(5,2) NULL,
    Pente DECIMAL(5,2) NULL,
    Translation DECIMAL(5,2) NULL,
    Consigne_actuelle_ambiante DECIMAL(5,2) NULL,
    Consigne_actuelle_ECS DECIMAL(5,2) NULL,
    Consigne_PAC DECIMAL(5,2) NULL,
    Temperature_exterieure DECIMAL(5,2) NULL,
    Temperature_ambiante_reelle DECIMAL(5,2) NULL,
    Temperature_depart DECIMAL(5,2) NULL,
    Temperature_retour DECIMAL(5,2) NULL,
    Temperature_ECS DECIMAL(5,2) NULL,
    Modulation DECIMAL(5,2) NULL,
    Regime_chauffe VARCHAR(50) NULL,
    Regime_ECS VARCHAR(50) NULL,
    Etat_resistance_1 DECIMAL(5,2) NULL,
    Etat_resistance_2 DECIMAL(5,2) NULL,
    Etat_resistance_ECS DECIMAL(5,2) NULL,
    Etat_PAC VARCHAR(50) NULL,
    Etat_ECS VARCHAR(100) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE donnees ADD UNIQUE (Jour);

CREATE USER 'pac_user'@'localhost' IDENTIFIED BY 'votre_mot_de_passe';
GRANT ALL PRIVILEGES ON tendancespac.* TO 'pac_user'@'localhost';
FLUSH PRIVILEGES;
```

---

## 8. Préparer la boîte mail (exemple Gmail)

1. Activer la validation en deux étapes sur le compte Google.
2. Créer un **mot de passe d'application** sur [https://myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords), le nommer par exemple « PAC » et le conserver (16 caractères, il ne sera plus affiché).
3. Activer l'accès IMAP dans Gmail : Paramètres → Transfert et POP/IMAP → Activer IMAP.

Avec un autre fournisseur (Outlook, OVH…), activer l'accès IMAP selon sa documentation : tout se saisit ensuite dans l'assistant.

---

## 9. Configurer le webserver OZW672

Le webserver doit envoyer chaque jour, par mail, le fichier CSV des relevés (tendance 1) :

1. Dans l'interface web du OZW672, importer la configuration de tendance fournie dans le dépôt : fichier [trend1.trx](trend1.trx) du dossier `documentation/` (import de fichier de tendance, voir le manuel du OZW672).
2. Paramétrer l'envoi du rapport de tendance par mail vers votre adresse (fonction d'envoi de messages du OZW672, voir son manuel).

---

## 10. Première ouverture : l'assistant d'installation

Ouvrir **http://pac/public/** : la première ouverture lance l'**assistant de première installation**, qui guide le paramétrage complet :

- boîte de réception (serveur IMAP, objet des mails, expéditeur) et tri des mails ;
- répertoire de stockage des données (un seul répertoire à choisir : l'application crée elle-même tous ses sous-répertoires) ;
- base MySQL (hôte, base, table) et webserver OZW672 (adresse IP, répertoire de sortie) ;
- journal de l'application (activation, niveau de détails) ;
- identifiants de chaque connexion (boîte mail, MySQL, OZW672).

Chaque connexion est **testée réellement avant l'enregistrement** : rien n'est sauvegardé tant que tout ne fonctionne pas. La configuration est écrite par l'application elle-même : **aucun fichier n'est à créer ni éditer à la main**.

---

## 11. Utiliser l'application

- Onglet **Accueil** : importer les mails et les fichiers dans la base de données.
- Onglet **Graphe historique** : choisir une période, afficher le graphe.
- Onglet **Loi d'eau** : analyser les réglages de la PAC et comparer aux valeurs recommandées.
- Onglet **Sauvegarde des paramètres** : exporter l'inventaire des paramètres en CSV.
- Onglet **Réglages** : ajuster chaque paramètre (les connexions sont re-testées avant chaque enregistrement).

---

## Accès depuis un autre poste du réseau local

L'application fonctionne aussi bien en local qu'en client/serveur. Depuis un autre navigateur du réseau :

- **par nom** : ajouter `192.168.1.10  pac` dans le fichier `hosts` du poste client (remplacer l'IP par celle du serveur), puis ouvrir `http://pac/public/` ;
- **par adresse IP** : ouvrir `http://192.168.1.10/public/` (ajouter l'IP du serveur en `ServerAlias` du VirtualHost).

---

## En cas de problème

- **Icône WampServer orange** : un service n'est pas démarré → redémarrer les services.
- **Page blanche ou erreur 500** : vérifier les extensions PHP (étape 3).
- **L'import échoue** : vérifier `local_infile` et `mysqli.allow_local_infile` (étapes 3 et 4).
- **Comportement inattendu** : consulter le journal de l'application, fichier `journal-AAAA-MM.log` du mois en cours dans le sous-répertoire `Journal` du répertoire de stockage des données : chaque action et chaque erreur y est tracée.
