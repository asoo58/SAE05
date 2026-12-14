# SAÉ 5 — Les Jardins de Cocagne

Application web développée avec **Symfony 8.1** (**PHP 8.4**), **PostgreSQL 16** avec l'extension **`pgvector`** et conteneurisée avec **Docker Compose**.

## Équipe

- **Alyssia Frey**
- **Asya Elik**

---

## Organisation des branches Git

| Branche | Rôle |
| --- | --- |
| `main` | **Branche principale fonctionnelle (branche évaluée)** : contient uniquement du code stable et prêt à démarrer. Chaque push sur `main` exécute la CI (`.github/workflows/ci.yml`) et publie l'image Docker de production sur GitHub Container Registry (`.github/workflows/docker-publish.yml`). |
| `dev` | **Branche de développement en cours** : regroupe les fonctionnalités en cours d'intégration avant validation et fusion vers `main`. |

---

## Variables de ports (`.env.example` / `.env`)

Pour éviter toute collision de ports sur la machine de test, **100 % des ports exposés sur l'hôte** par `compose.yaml`, `compose.override.yaml` et `compose.prod.yaml` sont configurables dans `.env` (modèle dans `.env.example`) :

| Variable `.env` | Port hôte par défaut | Port conteneur | Service Docker | Mode(s) |
| --- | --- | --- | --- | --- |
| `APP_PORT` | `8090` | `8080` | `php` (Application Symfony 8.1) | Dev & Prod |
| `DB_PORT` | `5432` | `5432` | `database` (`pgvector/pgvector:pg16`) | Dev & Prod |
| `APP_DB_ADMIN_PORT` | `8091` | `80` | `db_admin` (`dpage/pgadmin4:latest`) | Dev (et Prod via `--profile tools`) |
| `OSRM_PORT` | `5000` | `5000` | `osrm` (`ghcr.io/project-osrm/osrm-backend`) | Dev (et Prod via `--profile osrm`) |
| `MAILER_SMTP_PORT` | `1025` | `1025` | `mailer` (`axllent/mailpit`, SMTP) | Dev (`compose.override.yaml`) |
| `MAILER_UI_PORT` | `8025` | `8025` | `mailer` (`axllent/mailpit`, interface web) | Dev (`compose.override.yaml`) |

> **Remarque importante** : `DB_PORT` modifie uniquement le port exposé sur votre machine hôte. Sur le réseau interne Docker, PostgreSQL écoute toujours sur le port `5432`, donc `DATABASE_URL` reste automatiquement fonctionnelle même si vous changez `DB_PORT` (ex. `DB_PORT=5433`).

---

## Prérequis

- [Git](https://git-scm.com/)
- [Docker](https://www.docker.com/) et **Docker Compose v2** (démarré)

---

## Configuration 1 : Mode développement (avec les fichiers sources locaux)

Cette configuration monte les sources locales dans le conteneur `php` (cible `dev` du `Dockerfile` multi-stage) via `compose.yaml` + `compose.override.yaml`.

### 1. Cloner le dépôt (branche `main`)

```bash
git clone https://github.com/asoo58/SAE05.git
cd SAE05
git checkout main
```

### 2. Configurer l'environnement (`.env`)

Copiez le fichier modèle `.env.example` vers `.env` :

```bash
cp .env.example .env
```

Adaptez si besoin les ports (tableau ci-dessus) et les identifiants dans `.env` (`POSTGRES_USER`, `POSTGRES_PASSWORD`, `POSTGRES_DB`, `JWT_PASSPHRASE`, `APP_SECRET`, etc.).

### 3. Démarrer les conteneurs Docker

#### Option A — Démarrage complet (avec le routage OSRM)

Le dossier `osrm-data/` étant ignoré par Git, préparez une première fois le graphe routier `lorraine-latest.osrm` (algorithme MLD) :

```bash
mkdir -p osrm-data
curl -L -o osrm-data/lorraine-latest.osm.pbf https://download.geofabrik.de/europe/france/lorraine-latest.osm.pbf

docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-extract -p /opt/car.lua /data/lorraine-latest.osm.pbf
docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-partition /data/lorraine-latest.osrm
docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-customize /data/lorraine-latest.osrm
```

Puis démarrez tous les services :

```bash
docker compose up -d --build
```

#### Option B — Démarrage ciblé sans OSRM

Si `./osrm-data/lorraine-latest.osrm` n'est pas présent sur la machine de test, démarrez uniquement l'application, la base de données, pgAdmin et Mailpit :

```bash
docker compose up -d --build php database db_admin mailer
```

*(Le routage OSRM reste disponible via le serveur public `https://router.project-osrm.org` configuré par défaut dans `.env.example` ; le service Docker local reste optionnel.)*

### 4. Installer les dépendances PHP et générer les clés JWT

```bash
# Installer les dépendances Composer dans le conteneur php
docker compose exec php composer install

# Générer la paire de clés RSA pour l'API JWT (config/jwt/private.pem et public.pem)
docker compose exec php php bin/console lexik:jwt:generate-keypair --skip-if-exists
```

### 5. Exécuter les migrations Doctrine

```bash
# Créer la base de données si elle n'existe pas encore
docker compose exec php php bin/console doctrine:database:create --if-not-exists

# Appliquer toutes les migrations
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
```

### 6. Charger les fixtures, indexer les recettes et vider le cache

```bash
# Charger les fixtures Doctrine (structure, utilisateurs, dépôts, véhicules, abonnements, recettes, tournées)
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction

# Calculer et mettre à jour les index de recherche des recettes (tsvector + pgvector 768 dimensions)
docker compose exec php php bin/console app:recettes:indexer

# Vider le cache Symfony
docker compose exec php php bin/console cache:clear
```

---

## Configuration 2 : Mode production (image Docker construite par workflow, sans build local)

Cette configuration utilise `compose.prod.yaml` et l'image préconstruite publiée sur **GitHub Container Registry** (`ghcr.io/asoo58/sae05:latest`) par le workflow `.github/workflows/docker-publish.yml` : **aucune directive `build:` ni aucun montage de fichiers sources locaux** n'est utilisé.

L'image de production embarque déjà :
- le code source applicatif,
- les dépendances Composer (`--no-dev --optimize-autoloader`),
- les assets compilés (`importmap:install`, `assets:install`, `asset-map:compile`),
- le cache Symfony préchauffé en environnement `prod` (`APP_ENV=prod`, `APP_DEBUG=0`).

### 1. Configurer `.env`

```bash
cp .env.example .env
```

Dans `.env`, vérifiez au minimum :
- les ports souhaités (`APP_PORT`, `DB_PORT`, etc.),
- les secrets de production (`APP_SECRET`, `POSTGRES_PASSWORD`, `JWT_PASSPHRASE`),
- l'image cible : `APP_IMAGE=ghcr.io/asoo58/sae05:latest` (valeur par défaut).

> **Note GHCR** : le package `ghcr.io/asoo58/sae05` doit être configuré en visibilité **Public** dans GitHub Packages pour permettre `docker compose -f compose.prod.yaml pull` sans authentification préalable.

### 2. Télécharger l'image et démarrer la stack (sans build)

```bash
docker compose -f compose.prod.yaml pull && docker compose -f compose.prod.yaml up -d
```

Services optionnels en mode production (au besoin) :
- Avec **pgAdmin 4** : `docker compose -f compose.prod.yaml --profile tools up -d`
- Avec **OSRM** (si `./osrm-data/lorraine-latest.osrm` est préparé) : `docker compose -f compose.prod.yaml --profile osrm up -d`

### 3. Initialiser la base de données et les clés JWT

```bash
# Générer la paire de clés RSA pour l'API JWT (stockée dans le volume Docker persistant jwt_keys)
docker compose -f compose.prod.yaml exec php php bin/console lexik:jwt:generate-keypair --skip-if-exists

# Créer la base de données si besoin et exécuter les migrations Doctrine
docker compose -f compose.prod.yaml exec php php bin/console doctrine:database:create --if-not-exists
docker compose -f compose.prod.yaml exec php php bin/console doctrine:migrations:migrate --no-interaction
```

### 4. Charger les données de démonstration et indexer les recettes

> **À noter concernant les fixtures en production** : l'image de production étant construite avec `composer install --no-dev`, `doctrine/doctrine-fixtures-bundle` (dépendance de développement) n'y est pas embarqué.

Pour peupler la base en production :
- Importez votre script SQL de démonstration directement dans PostgreSQL (`psql` ou via **pgAdmin 4** lancé avec `--profile tools` sur `http://localhost:${APP_DB_ADMIN_PORT}`) :
  ```bash
  docker compose -f compose.prod.yaml exec -T database psql -U "${POSTGRES_USER:-app_user}" -d "${POSTGRES_DB:-app_db}" < chemin/vers/jeu_de_donnees.sql
  ```
- *(Ou, si vous avez initialisé les fixtures en mode dev, exportez la base avec `pg_dump` et importez-la en prod.)*
- Une fois les données chargées, exécutez l'indexation des recettes (si le module de commande est présent sur la branche) :
  ```bash
  docker compose -f compose.prod.yaml exec php php bin/console app:recettes:indexer
  ```

---

## Fonctionnalités et accès

### URLs d'accès dynamiques

Les ports ci-dessous correspondent aux variables définies dans `.env` (valeurs par défaut entre parenthèses) :

| Page / Service | URL (variable de port) | URL par défaut |
| --- | --- | --- |
| Accueil | `http://localhost:${APP_PORT}` | http://localhost:8090 |
| Carte de livraison interactive | `http://localhost:${APP_PORT}/carte-livraison` | http://localhost:8090/carte-livraison |
| Module Recettes | `http://localhost:${APP_PORT}/recettes` | http://localhost:8090/recettes |
| Formulaire de contact | `http://localhost:${APP_PORT}/contact` | http://localhost:8090/contact |
| Mentions légales | `http://localhost:${APP_PORT}/mentions-legales` | http://localhost:8090/mentions-legales |
| Documentation API (page intégrée) | `http://localhost:${APP_PORT}/documentation-api` | http://localhost:8090/documentation-api |
| Swagger UI (`nelmio/api-doc-bundle`) | `http://localhost:${APP_PORT}/api/doc` | http://localhost:8090/api/doc |
| Spécification OpenAPI (JSON) | `http://localhost:${APP_PORT}/api/doc.json` | http://localhost:8090/api/doc.json |
| pgAdmin 4 | `http://localhost:${APP_DB_ADMIN_PORT}` | http://localhost:8091 |
| Serveur OSRM | `http://localhost:${OSRM_PORT}` | http://localhost:5000 |
| Mailpit Web UI (dev uniquement) | `http://localhost:${MAILER_UI_PORT}` | http://localhost:8025 |

### Aperçu des modules

- **Accueil et pages institutionnelles** (`/`, `/contact`, `/mentions-legales`) : présentation de la plateforme et prise de contact.
- **Carte de livraison interactive** (`/carte-livraison`) :
  - Visualisation cartographique des dépôts et des tournées avec **Leaflet**.
  - Calcul d'itinéraire routier via **OSRM** (`/carte-livraison/calculer-itineraire`).
  - Optimisation automatique de l'ordre des dépôts (glouton plus proche voisin + amélioration locale 2-opt via `/carte-livraison/optimiser`).
  - Prévisualisation de la feuille de route (`/carte-livraison/feuille-de-route`) avec planning, onglets et enregistrement de la dernière tournée en session.
- **Module Recettes** (`/recettes`) :
  - CRUD complet (`/recettes/nouvelle`, `/recettes/{id}`, `/recettes/{id}/modifier`, `/recettes/{id}/supprimer`).
  - Recherche combinée textuelle PostgreSQL (`tsvector`) et sémantique (`pgvector`, vecteurs de **768 dimensions**), alimentée par `php bin/console app:recettes:indexer`.
  - Filtrage par panier / produit et par saison, partage national entre structures, checklist interactive d'ingrédients et ajustement dynamique des quantités.
- **API REST & Documentation** (`/api/...`, `/api/doc`, `/documentation-api`) :
  - Documentation interactive générée avec **`nelmio/api-doc-bundle`**.
  - Toutes les routes `/api/*` (hors `/api/login_check` et `/api/doc`) sont sécurisées par **JWT**.
- **Fiches ADR & documentation projet** :
  - Décisions d'architecture documentées dans `document/fiche_adr/` (`adr01.md` à `adr09.md`).
  - Compte-rendu API disponible dans `document/compte_rendu_api.md`.

### Authentification sur l'API REST (JWT)

1. Récupérez un jeton via `POST http://localhost:${APP_PORT}/api/login_check` (`Content-Type: application/json`) :
   ```json
   {
     "username": "prof@cocagne.fr",
     "password": "test"
   }
   ```
2. Copiez la valeur du champ `token`.
3. Dans Swagger UI (`http://localhost:${APP_PORT}/api/doc` ou `/documentation-api`), cliquez sur **Authorize** et saisissez le token (ou passez l'en-tête `Authorization: Bearer <token>` dans votre client HTTP).

---

## Identifiants de test

### Comptes applicatifs et API (chargés via `src/DataFixtures/AppFixtures.php`)

| Rôle | Email (`username`) | Mot de passe |
| --- | --- | --- |
| Administrateur (`ROLE_ADMIN`) | `prof@cocagne.fr` | `test` |
| Employé (`ROLE_USER`) | `employe@cocagne.fr` | `test` |
| Adhérent (`ROLE_USER`) | `client@cocagne.fr` | `test` |

*(9 autres comptes adhérents sont également créés par `AppFixtures`, tous avec le mot de passe `test`.)*

### pgAdmin 4

Connectez-vous sur `http://localhost:${APP_DB_ADMIN_PORT}` (par défaut `http://localhost:8091`) avec `POSTGRES_EMAIL` et `POSTGRES_PASSWORD` définis dans `.env` (par défaut : `admin@example.com` / `change_this_password`). Pour enregistrer le serveur PostgreSQL dans pgAdmin, utilisez l'hôte `database`, le port `5432` et les identifiants `POSTGRES_USER` / `POSTGRES_PASSWORD`.

---

## Commandes courantes et tests (mode développement)

```bash
# Démarrer / arrêter la stack de développement
docker compose up -d
docker compose down

# Démarrer / arrêter la stack de production
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml down

# Valider la syntaxe et la résolution des ports des fichiers Compose
docker compose config
docker compose -f compose.prod.yaml config

# Lancer la suite de tests PHPUnit (mode dev)
docker compose exec php php bin/phpunit

# Contrôles de syntaxe Symfony (mode dev)
docker compose exec php php bin/console lint:yaml config --parse-tags --env=test
docker compose exec php php bin/console lint:twig templates --env=test
docker compose exec php php bin/console lint:container --env=test
```

---

## Dépannage rapide

### Erreur PostgreSQL `FATAL: sorry, too many clients already`

Ce blocage survient fréquemment lorsque plusieurs onglets ou requêtes restent ouverts dans **pgAdmin 4** en parallèle des connexions Symfony :

1. Fermez les onglets et sessions inutilisés dans pgAdmin 4 (ou redémarrez le conteneur `database` : `docker compose restart database` en dev, ou `docker compose -f compose.prod.yaml restart database` en prod).
2. Si besoin, augmentez `max_connections` côté PostgreSQL (par exemple en ajoutant `command: postgres -c max_connections=200` au service `database`, puis en relançant le conteneur).

### Erreurs lors des fixtures ou d'un import SQL

Assurez-vous que **toutes les migrations Doctrine** ont bien été exécutées avant de charger les fixtures ou un script SQL :

```bash
docker compose exec php php bin/console doctrine:migrations:status
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
```

Si la recherche textuelle ou sémantique sur `/recettes` ne retourne aucun résultat après un import de données, relancez l'indexation :

```bash
docker compose exec php php bin/console app:recettes:indexer
docker compose exec php php bin/console cache:clear
```

### Le conteneur `osrm` ne démarre pas ou boucle en erreur

Le service `osrm` exige la présence des fichiers `./osrm-data/lorraine-latest.osrm*` générés localement. Si vous n'avez pas encore téléchargé/traité les données routières :

- **En mode développement** : générez les fichiers OSRM avec les commandes de la [Configuration 1 — Option A](#option-a--démarrage-complet-avec-le-routage-osrm), ou démarrez uniquement les autres services :
  ```bash
  docker compose up -d php database db_admin mailer
  ```
- **En mode production** : `osrm` est placé sous le profil optionnel `osrm` et ne démarre pas par défaut avec `docker compose -f compose.prod.yaml up -d`. Activez-le uniquement une fois les données préparées via `docker compose -f compose.prod.yaml --profile osrm up -d`.
