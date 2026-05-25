# SmartLearn - LMS Intelligent

**Projet realise par Kenza Lounis**

SmartLearn est un projet de genie logiciel autour d'une plateforme LMS intelligente. Il combine une application web, une API PHP, une base de donnees MySQL et des documents UML/de conception.

## Objectif

Le projet propose une plateforme d'apprentissage avec deux profils principaux :

- enseignants : creation et gestion de cours/modules ;
- etudiants : inscription, suivi de progression et consultation des ressources.

Une logique de recommandation simple propose des cours selon le niveau et la popularite.

## Structure

```text
index.html        Interface web
api.php           API REST PHP
setup.php         Script d'initialisation local
schema.sql        Schema MySQL
uploads/pdfs/     Dossier des PDF ajoutes par les enseignants
docs/             Rapport, presentation et diagrammes UML
```

## Documents

Le dossier `docs/` contient le rapport, la presentation et les diagrammes UML du projet.

## Configuration

Les informations sensibles ne sont pas codees en dur. L'API lit la configuration depuis des variables d'environnement :

```text
SMARTLEARN_DB_HOST
SMARTLEARN_DB_NAME
SMARTLEARN_DB_USER
SMARTLEARN_DB_PASS
SMARTLEARN_JWT_SECRET
SMARTLEARN_TEACHER_PASSWORD
```

Des valeurs locales par defaut existent pour faciliter les tests, mais il faut changer `SMARTLEARN_JWT_SECRET` en environnement reel.

## Installation locale

1. Placer le projet dans un serveur local type XAMPP/WAMP.
2. Creer une base MySQL `smartlearn`.
3. Importer `schema.sql`.
4. Configurer les variables d'environnement si necessaire.
5. Lancer une fois `setup.php` pour creer le compte enseignant.
6. Ouvrir `index.html` via le serveur local.

## Fonctionnalites

- Inscription et connexion.
- Authentification par JWT.
- Gestion des cours et modules.
- Upload de ressources PDF.
- Suivi de progression.
- Recommandations selon niveau et popularite.
- Documents UML et rapport de conception.

## Securite

Le projet original contenait des valeurs de configuration directement dans les fichiers PHP. Cette version nettoyee utilise des variables d'environnement pour eviter de publier des secrets.

