# PAC — Suivi de pompe à chaleur

Application web de suivi d'une pompe à chaleur Atlantic Alféa Extensa (ou de toute PAC équipée d'une carte Siemens RVS21) connectée à un webserver Siemens OZW672.

## Fonctionnalités

- 📥 **Import automatique** : les relevés envoyés chaque jour par le webserver (fichiers CSV reçus par mail) sont récupérés et stockés dans une base MySQL
- 📊 **Graphe historique** : températures, consignes, modulation et puissance sur la période de votre choix
- 📈 **Loi d'eau** : analyse de vos relevés et calcul des réglages Pente / Translation recommandés pour votre maison
- 💾 **Sauvegarde des paramètres** : export CSV de l'inventaire complet des paramètres de la PAC et/ou du serveur
- 📓 **Journal** : chaque action et chaque erreur de l'application est historisée
- 🌙 Thème sombre / clair, accès possible depuis le réseau local

## Installation

Guide complet pour installer l'application de zéro : [documentation/Installation.md](documentation/Installation.md).

Aucun fichier à créer ni éditer à la main : à la première ouverture, un assistant teste chaque connexion et enregistre la configuration (boîte mail, base de données, webserver).

### Versions compatibles

- **WampServer** : 3.2.6 ou supérieure
- **Apache** : 2.4.x (compatible également avec 2.2)
- **PHP** : 7.4 ou supérieure (testé avec 8.3)
- **MySQL** : 5.7 ou supérieure (testé avec 8.0)

## Matériel compatible

- Pompe à chaleur Atlantic Alféa Extensa (ou toute PAC équipée d'une carte Siemens RVS21, chauffage sur un seul circuit)
- Webserver Siemens OZW672 (envoi des relevés par mail)

La configuration de tendance à importer dans le OZW672 est fournie : [documentation/trend1.trx](documentation/trend1.trx).
