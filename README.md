# Réseau de médiathèques — PFE Challenge EMC (sujet 4)

Application Symfony 7.4 / PHP 8.3 / MySQL 8 de gestion d'un réseau de deux médiathèques à Agadir :
catalogue (œuvres, éditions, exemplaires), adhérents, prêts, réservations, pénalités et transferts entre sites.

Documentation : [modèle de données](docs/MODELE.md) · [journal des décisions](docs/DECISIONS.md).

## Installation (dev)

```bash
composer install
cp .env.example .env.local   # puis y mettre les vrais identifiants MySQL (fichier non versionné)
php bin/console doctrine:migrations:migrate
php bin/console doctrine:fixtures:load      # données de démonstration (~6 s ; plus rapide avec --no-debug)
```

## Données de démonstration

Générées par `src/Story/AppStory.php` (Foundry + Faker, seed fixe), avec des dates relatives au jour du chargement :

- 2 sites : Médiathèque Centre et Médiathèque Talborjt ; 3 formules : Jeune, Standard, Famille ;
- 300 œuvres (livres, BD, DVD), 400 éditions, 600 exemplaires — dont une cinquantaine d'œuvres réelles
  (Camus, Ben Jelloun, Choukri, Slimani, Maalouf, Hergé, Satrapi, Ayouch, Touzani…) ;
- 150 adhérents (dont ~15 % d'abonnements expirés), ~700 prêts rendus, ~90 prêts en cours dont 14 en retard,
  des réservations (en file, à retirer, en transit, historiques), des pénalités et des transferts.

Autre jeu de données : `FIXTURES_SEED=42 php bin/console doctrine:fixtures:load` (les invariants sont testés sur plusieurs seeds).

Les rééditions et les ISBN du catalogue de démo sont fictifs (ISBN à clé valide), sauf L'Étranger en Folio.

### Comptes de démo

| E-mail | Mot de passe | Rôle | Remarque |
|---|---|---|---|
| `admin@demo.ma` | `admin123` | `ROLE_ADMIN` | |
| `biblio@demo.ma` | `biblio123` | `ROLE_BIBLIOTHECAIRE` | |
| `adherent@demo.ma` | `adherent123` | `ROLE_USER` | Salma Amrani, carte AGA-00001 : 2 prêts en cours, 1 réservation en file |

L'adhérent **AGA-00002** a plus de 20 MAD de pénalités impayées (cas « prêts bloqués »).

> Mots de passe volontairement simples : comptes de démonstration uniquement, jamais en production.

## Back-office

`php -S 127.0.0.1:8000 -t public` (ou `symfony serve`), puis http://127.0.0.1:8000/login avec `biblio@demo.ma` / `biblio123`.

- `/admin` (EasyAdmin 5), réservé à `ROLE_BIBLIOTHECAIRE` (`ROLE_ADMIN` en hérite) : tableau de bord
  (disponibilités, prêts en cours et en retard, réservations, impayés) et CRUD du catalogue, des adhérents,
  des formules et des sites.
- Prêts, réservations, pénalités et transferts sont **en lecture seule**, de même que le statut et le site
  actuel des exemplaires : ils ne changeront que par les services métier.
- Pas de suppression (historique et clés étrangères), sauf pour les contributions.
- Prérequis : extension PHP `intl` (installée par le Dockerfile du devcontainer).

### Derrière un proxy (GitHub Codespaces)

Le proxy de Codespaces transmet l'hôte et le schéma réels dans les en-têtes `X-Forwarded-*`. Symfony ne les lit
que pour les proxys déclarés dans la variable `TRUSTED_PROXIES` ; sinon les liens absolus (redirections vers
`/login`, liens d'EasyAdmin) pointent vers `http://localhost:8000`. En dev, dans `.env.local` :

```dotenv
TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR
```

La variable n'est volontairement pas définie dans `.env` (versionné) : sans elle, aucun proxy n'est de confiance.
Justification dans [DECISIONS.md](docs/DECISIONS.md#proxys-de-confiance-trusted_proxies).

## Tests

Base de test `app_test` (identifiants dans `.env.test.local`, non versionné) :

```bash
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate --env=test --no-interaction
php bin/phpunit
```

Chaque test tourne dans une transaction annulée à la fin (`dama/doctrine-test-bundle`), sauf les tests de
concurrence (`#[SkipDatabaseRollback]`), qui ont besoin de vraies validations en base et l'effacent ensuite.

`tests/Integration/DonneesDemoTest.php` charge les données de démonstration et vérifie volumes et invariants
(aucun prêt qui se chevauche, statut `EMPRUNTE` ⇔ prêt en cours, quotas de formule respectés).
