# SAÉ 5 — Les Jardins de Cocagne

Application web développée avec **Symfony 8.1** (**PHP 8.4**), **PostgreSQL 16** avec l'extension **`pgvector`** et conteneurisée avec **Docker Compose**.

## Équipe

- **Alyssia Frey**
- **Asya Elik**

---

## Organisation des branches Git

| Branche | Rôle |
| --- | --- |
| `main` | **Branche principale fonctionnelle (branche évaluée)** : contient le code stable et prêt à démarrer. Chaque push sur `main` lance la CI (`.github/workflows/ci.yml`) et construit/publie l'image Docker de production sur GitHub Container Registry (`.github/workflows/docker-publish.yml`). |
| `dev` | **Branche d'intégration / développement en cours** : regroupe les développements avant fusion par Pull Request vers `main`. |

---

## Accès libre aux modules web vs sécurité de l'API REST

- **Modules web en accès libre (sans connexion)** : pour faciliter les tests et l'évaluation, toutes les pages web de l'application (accueil `/`, carte de livraison et tournées `/carte-livraison`, feuille de route PDF, contact `/contact`, mentions légales `/mentions-legales`, page documentation API `/documentation-api`) sont **100 % accessibles directement sans login, sans formulaire de connexion et sans rôle administrateur**.
- **Base de données complète conservée** : l'ensemble des tables et entités utilisateurs/rôles (`utilisateur`, `groupe`, `utilisateur_groupe`, `adherent`, `employe`, `chauffeur`, etc.) est conservé intact dans le schéma PostgreSQL.
- **API REST sécurisée par JWT uniquement sur `/api/*`** : seule l'API REST (`/api/*`, hors `/api/login_check` et `/api/doc`) requiert un jeton **JWT** (`lexik/jwt-authentication-bundle`), configuré dans `config/packages/security.yaml`.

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

> **Remarque** : `DB_PORT` modifie uniquement le port exposé sur la machine hôte. Sur le réseau interne Docker, PostgreSQL écoute toujours sur le port `5432`, donc `DATABASE_URL` reste automatiquement fonctionnelle même si vous changez `DB_PORT` (ex. `DB_PORT=5433`).

---

## Prérequis

- [Git](https://git-scm.com/)
- [Docker](https://www.docker.com/) et **Docker Compose v2** (démarré)

---

## Configuration 1 — Mode développement (avec les fichiers sources locaux)

Cette configuration monte les sources locales dans le conteneur `php` (cible `dev` du `Dockerfile` multi-stage) via `compose.yaml` et `compose.override.yaml`.

### 1. Cloner le dépôt (branche `main`)

```bash
git clone https://github.com/asoo58/SAE05.git
cd SAE05
git checkout main
```

### 2. Configurer l'environnement (`.env`)

```bash
cp .env.example .env
```

Adaptez si nécessaire les ports du tableau ci-dessus et les identifiants dans `.env` (`POSTGRES_USER`, `POSTGRES_PASSWORD`, `POSTGRES_DB`, `JWT_PASSPHRASE`, `APP_SECRET`).

### 3. Démarrer les conteneurs Docker

#### Option A — Démarrage complet (avec le routage OSRM)

Le dossier `osrm-data/` étant ignoré par Git, générez une première fois le graphe routier `lorraine-latest.osrm` (algorithme MLD) :

```bash
mkdir -p osrm-data
curl -L -o osrm-data/lorraine-latest.osm.pbf https://download.geofabrik.de/europe/france/lorraine-latest.osm.pbf

docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-extract -p /opt/car.lua /data/lorraine-latest.osm.pbf
docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-partition /data/lorraine-latest.osrm
docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-customize /data/lorraine-latest.osrm
```

Puis lancez l'ensemble de la stack :

```bash
docker compose up -d --build
```

#### Option B — Démarrage ciblé sans OSRM

Si `./osrm-data/lorraine-latest.osrm` n'est pas présent sur la machine de test, démarrez uniquement l'application, la base de données, pgAdmin et Mailpit :

```bash
docker compose up -d --build php database db_admin mailer
```

*(Toutes les pages et l'API fonctionnent normalement, à l'exception du calcul et de l'optimisation d'itinéraires routiers OSRM sur `/carte-livraison`.)*

### 4. Installer les dépendances, générer les clés JWT et initialiser la base

```bash
# Installer les dépendances Composer dans le conteneur php
docker compose exec php composer install

# Générer la paire de clés RSA pour l'API JWT (config/jwt/private.pem et public.pem)
docker compose exec php php bin/console lexik:jwt:generate-keypair --skip-if-exists

# Créer la base de données si elle n'existe pas encore et exécuter les migrations Doctrine
docker compose exec php php bin/console doctrine:database:create --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction

# Charger le jeu de données de démonstration (src/DataFixtures/AppFixtures.php)
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction

# Vider le cache Symfony
docker compose exec php php bin/console cache:clear
```

---

## Configuration 2 — Mode production (image Docker construite par workflow, sans construction locale)

Cette configuration utilise `compose.prod.yaml` et l'image préconstruite publiée sur **GitHub Container Registry** (`ghcr.io/asoo58/sae05:latest`) par `.github/workflows/docker-publish.yml` : **aucune directive `build:` ni aucun montage de sources locales** n'est utilisé.

L'image de production embarque déjà le code source, les dépendances Composer (`--no-dev --optimize-autoloader`), les assets compilés (`importmap:install`, `assets:install`, `asset-map:compile`) et le cache Symfony préchauffé (`APP_ENV=prod`, `APP_DEBUG=0`).

### 1. Configurer `.env`

```bash
cp .env.example .env
```

Adaptez si besoin les ports (`APP_PORT`, `DB_PORT`, etc.) et les secrets (`APP_SECRET`, `POSTGRES_PASSWORD`, `JWT_PASSPHRASE`). Par défaut, `APP_IMAGE=ghcr.io/asoo58/sae05:latest`.

> **Note GHCR** : le package `ghcr.io/asoo58/sae05` doit être en visibilité **Public** sur GitHub Packages pour permettre `docker compose -f compose.prod.yaml pull` sans authentification préalable.

### 2. Télécharger l'image et démarrer la stack (sans build)

```bash
docker compose -f compose.prod.yaml pull && docker compose -f compose.prod.yaml up -d
```

Services optionnels en mode production :
- Avec **pgAdmin 4** : `docker compose -f compose.prod.yaml --profile tools up -d`
- Avec **OSRM** (si `./osrm-data/lorraine-latest.osrm` est préparé) : `docker compose -f compose.prod.yaml --profile osrm up -d`

### 3. Initialiser les clés JWT et la base de données

```bash
# Générer la paire de clés RSA pour l'API JWT (stockée dans le volume Docker persistant jwt_keys)
docker compose -f compose.prod.yaml exec php php bin/console lexik:jwt:generate-keypair --skip-if-exists

# Créer la base si besoin et appliquer les migrations Doctrine
docker compose -f compose.prod.yaml exec php php bin/console doctrine:database:create --if-not-exists
docker compose -f compose.prod.yaml exec php php bin/console doctrine:migrations:migrate --no-interaction
```

> **Chargement de données en production** : l'image `prod` étant construite avec `composer install --no-dev`, `doctrine/doctrine-fixtures-bundle` (dépendance `require-dev`) n'est pas inclus dans cette image. Pour peupler la base en production, importez un dump SQL via `psql` ou via **pgAdmin 4** (`--profile tools`) :
> ```bash
> docker compose -f compose.prod.yaml exec -T database psql -U "${POSTGRES_USER:-app_user}" -d "${POSTGRES_DB:-app_db}" < dump.sql
> ```

---

## Accès, modules et API REST

### URLs d'accès (ports pilotés par `.env`)

| Page / Service | URL dynamique | URL par défaut | Accès |
| --- | --- | --- | --- |
| Accueil | `http://localhost:${APP_PORT}` | http://localhost:8090 | Libre |
| Carte de livraison interactive | `http://localhost:${APP_PORT}/carte-livraison` | http://localhost:8090/carte-livraison | Libre |
| Feuille de route (aperçu / PDF) | `http://localhost:${APP_PORT}/carte-livraison/feuille-de-route` | http://localhost:8090/carte-livraison/feuille-de-route | Libre |
| Formulaire de contact | `http://localhost:${APP_PORT}/contact` | http://localhost:8090/contact | Libre |
| Mentions légales | `http://localhost:${APP_PORT}/mentions-legales` | http://localhost:8090/mentions-legales | Libre |
| Documentation API (page intégrée) | `http://localhost:${APP_PORT}/documentation-api` | http://localhost:8090/documentation-api | Libre |
| Swagger UI (`nelmio/api-doc-bundle`) | `http://localhost:${APP_PORT}/api/doc` | http://localhost:8090/api/doc | Libre |
| Spécification OpenAPI (JSON) | `http://localhost:${APP_PORT}/api/doc.json` | http://localhost:8090/api/doc.json | Libre |
| Endpoints API REST (`/api/*`) | `http://localhost:${APP_PORT}/api/...` | http://localhost:8090/api/... | **JWT** |
| pgAdmin 4 | `http://localhost:${APP_DB_ADMIN_PORT}` | http://localhost:8091 | `POSTGRES_EMAIL` / `POSTGRES_PASSWORD` |
| Serveur OSRM | `http://localhost:${OSRM_PORT}` | http://localhost:5000 | Optionnel |
| Mailpit Web UI (dev uniquement) | `http://localhost:${MAILER_UI_PORT}` | http://localhost:8025 | Dev |

### Modules disponibles sur `main`

- **Accueil et pages institutionnelles** (`/`, `/contact`, `/mentions-legales`) : présentation de l'association, fonctionnement des paniers et prise de contact.
- **Carte de livraison interactive** (`/carte-livraison`) :
  - Visualisation cartographique **Leaflet** des dépôts et véhicules.
  - Calcul d'itinéraire routier via **OSRM** (`/carte-livraison/calculer-itineraire`).
  - Optimisation de l'ordre des dépôts (plus proche voisin + 2-opt via `/carte-livraison/optimiser`).
  - Prévisualisation de la feuille de route (`/carte-livraison/feuille-de-route`) et téléchargement **PDF** via **Dompdf** (`/carte-livraison/feuille-de-route/telecharger`).
- **API REST complète & Documentation Swagger** (`/api/*`, `/api/doc`, `/documentation-api`) :
  - 24 contrôleurs dans `src/Controller/Api/` couvrant l'ensemble du modèle de données (abonnements, adhérents, adhésions, calendriers, chauffeurs, dépôts, employés, étapes/livraisons/tournées, groupes, ingrédients, produits, recettes, règlements, saisons, structures, utilisateurs, véhicules).
  - Sécurisation **JWT** uniquement sur `/api/*`.
- **Documentation projet** :
  - Fiches ADR : `document/fiche_adr/` (`adr01.md` à `adr09.md`).
  - Compte-rendu API : `document/compte_rendu_api.md`.
  - Livrables : `document/livrables/`.

### Authentification JWT pour l'API REST (`/api/*`)

1. Récupérez un jeton via `POST http://localhost:${APP_PORT}/api/login_check` (`Content-Type: application/json`) :
   ```json
   {
     "username": "prof@cocagne.fr",
     "password": "test"
   }
   ```
2. Copiez le champ `token`.
3. Dans Swagger UI (`http://localhost:${APP_PORT}/api/doc` ou `/documentation-api`), cliquez sur **Authorize** et collez le token (ou utilisez l'en-tête `Authorization: Bearer <token>`).

#### Identifiants de test API (chargés via `src/DataFixtures/AppFixtures.php`)

| Rôle | Email (`username`) | Mot de passe |
| --- | --- | --- |
| Administrateur (`ROLE_ADMIN`) | `prof@cocagne.fr` | `test` |
| Employé (`ROLE_USER`) | `employe@cocagne.fr` | `test` |
| Adhérent (`ROLE_USER`) | `client@cocagne.fr` | `test` |

*(9 autres comptes adhérents sont également créés par `AppFixtures`, tous avec le mot de passe `test`.)*

---

## Commandes courantes et vérifications

```bash
# Valider les fichiers Docker Compose et les ports résolus
docker compose config
docker compose -f compose.prod.yaml config

# Arrêter les stacks
docker compose down
docker compose -f compose.prod.yaml down

# Tests PHPUnit et linters Symfony (mode dev)
docker compose exec php php bin/phpunit
docker compose exec php php bin/console lint:yaml config --parse-tags --env=test
docker compose exec php php bin/console lint:twig templates --env=test
docker compose exec php php bin/console lint:container --env=test
```

---

## Dépannage rapide

- **Collision de ports au démarrage** : modifiez la variable concernée dans `.env` (`APP_PORT`, `DB_PORT`, `APP_DB_ADMIN_PORT`, `OSRM_PORT`, `MAILER_SMTP_PORT`, `MAILER_UI_PORT`) puis relancez `docker compose up -d` (ou `docker compose -f compose.prod.yaml up -d`).
- **Erreur PostgreSQL `FATAL: sorry, too many clients already`** : fermez les onglets inutilisés dans pgAdmin 4 et redémarrez `database` (`docker compose restart database` ou `docker compose -f compose.prod.yaml restart database`).
- **Erreurs lors des fixtures ou d'un import SQL** : vérifiez que toutes les migrations Doctrine ont été jouées avant (`doctrine:migrations:status` puis `doctrine:migrations:migrate --no-interaction`).
- **Le conteneur `osrm` boucle en erreur** : `./osrm-data/lorraine-latest.osrm*` n'a pas encore été généré. En dev, lancez `docker compose up -d php database db_admin mailer` ; en prod, `osrm` est déjà désactivé par défaut (profil optionnel `--profile osrm`).
