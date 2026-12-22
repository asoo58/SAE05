# SAÉ 5 — Les Jardins de Cocagne

Application web développée avec **Symfony 8.1** (**PHP 8.4**), **PostgreSQL 16** avec l'extension **`pgvector`** et conteneurisée avec **Docker Compose**.

## Équipe

- **Alyssia Frey**
- **Asya Elik**

---

## Organisation des branches Git

| Branche | Rôle |
| --- | --- |
| `main` | **Branche principale fonctionnelle (branche évaluée)** : protégée (fusion via Pull Request uniquement). Chaque push / PR mergée sur `main` exécute la CI (`.github/workflows/ci.yml`) et construit/publie automatiquement l'image Docker de production sur **GitHub Container Registry** (`.github/workflows/docker-publish.yml`). |
| `dev` | **Branche de développement et d'intégration** : regroupe les développements avant ouverture d'une Pull Request vers `main`. |

---

## Variables de ports (`.env.example` / `.env`)

Pour éviter toute collision de ports sur la machine de test, **100 % des ports exposés sur l'hôte** par `compose.yaml`, `compose.override.yaml` et `compose.prod.yaml` sont configurables dans `.env` (modèle dans `.env.example`) :

| Variable `.env` | Port hôte par défaut | Port conteneur | Service Docker | Mode(s) / Profil |
| --- | --- | --- | --- | --- |
| `APP_PORT` | `8090` | `8080` | `php` (Application Symfony 8.1) | Dev & Prod (actif par défaut) |
| `DB_PORT` | `5432` | `5432` | `database` (`pgvector/pgvector:pg16`) | Dev & Prod (actif par défaut) |
| `APP_DB_ADMIN_PORT` | `8091` | `80` | `db_admin` (`dpage/pgadmin4:latest`) | Dev (`--profile db-tools`) · Prod (`--profile tools`) |
| `OSRM_PORT` | `5000` | `5000` | `osrm` (`ghcr.io/project-osrm/osrm-backend`) | Dev (`--profile local-routing`) · Prod (`--profile osrm`) |
| `MAILER_SMTP_PORT` | `1025` | `1025` | `mailer` (`axllent/mailpit`, SMTP) | Dev (`--profile mail`, `compose.override.yaml`) |
| `MAILER_UI_PORT` | `8025` | `8025` | `mailer` (`axllent/mailpit`, interface web) | Dev (`--profile mail`, `compose.override.yaml`) |

> **Remarque importante** : `DB_PORT` modifie uniquement le port exposé sur votre machine hôte. Sur le réseau interne Docker, PostgreSQL écoute toujours sur le port `5432`, donc `DATABASE_URL` reste fonctionnelle même si vous changez `DB_PORT` (ex. `DB_PORT=5433`).

---

## Prérequis

- [Git](https://git-scm.com/)
- [Docker](https://www.docker.com/) et **Docker Compose v2** (démarré)

---

## Configuration 1 : Mode développement (avec les fichiers sources locaux)

Cette configuration monte les sources locales (`./:/app`) dans le conteneur `php` (cible `dev` du `Dockerfile` multi-stage) via `compose.yaml` + `compose.override.yaml`.

### 1. Cloner le dépôt (branche `main`)

```bash
git clone https://github.com/asoo58/SAE05.git
cd SAE05
git checkout main
```

### 2. Créer le fichier `.env` à partir de `.env.example` *(obligatoire avant `docker compose up`)*

Sous **Linux / macOS / Git Bash** :

```bash
cp .env.example .env
```

Sous **Windows PowerShell** :

```powershell
Copy-Item .env.example .env
```

Adaptez si besoin les ports du tableau ci-dessus (`APP_PORT`, `DB_PORT`, etc.) et les identifiants dans `.env` (`POSTGRES_USER`, `POSTGRES_PASSWORD`, `POSTGRES_DB`, `APP_SECRET`, `JWT_PASSPHRASE`).

### 3. Démarrer les conteneurs Docker

#### Option A — Démarrage standard (Application + PostgreSQL)

```bash
docker compose up -d --build
```

*(Services optionnels activables à la demande : `--profile db-tools` pour pgAdmin 4, `--profile mail` pour Mailpit, `--profile local-routing` pour OSRM local.)*

#### Option B — Démarrage avec le routage OSRM local

Le dossier `osrm-data/` étant ignoré par Git, générez une première fois le graphe routier `lorraine-latest.osrm` (algorithme MLD) :

```bash
mkdir -p osrm-data
curl -L -o osrm-data/lorraine-latest.osm.pbf https://download.geofabrik.de/europe/france/lorraine-latest.osm.pbf

docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-extract -p /opt/car.lua /data/lorraine-latest.osm.pbf
docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-partition /data/lorraine-latest.osrm
docker run --rm -t -v "${PWD}/osrm-data:/data" ghcr.io/project-osrm/osrm-backend osrm-customize /data/lorraine-latest.osrm
```

Puis démarrez la stack avec le profil `local-routing` :

```bash
docker compose --profile local-routing up -d --build
```

### 4. Installer les dépendances Composer *(impérativement avant toute commande `bin/console` et avant d'ouvrir le navigateur)*

Le montage de volume `./:/app` rend `/app/vendor` vide après un `git clone`. Exécutez immédiatement :

```bash
docker compose exec -w /app php composer install
```

> **Sécurité au démarrage** : le script d'entrée `docker/dev-entrypoint.sh` vérifie automatiquement la présence de `/app/vendor/autoload_runtime.php` (et de `.env`) au lancement du conteneur `php` et déclenche `composer install --no-interaction --prefer-dist` si `vendor/` est absent. Attendez la fin de l'installation (visible via `docker compose logs -f php`) ou lancez directement la commande ci-dessus.

### 5. Générer les clés JWT, initialiser la base de données et charger les données

```bash
# Générer la paire de clés RSA pour l'API JWT (config/jwt/private.pem et public.pem)
docker compose exec -w /app php php bin/console lexik:jwt:generate-keypair --skip-if-exists

# Créer la base de données si elle n'existe pas encore
docker compose exec -w /app php php bin/console doctrine:database:create --if-not-exists

# Appliquer toutes les migrations Doctrine
docker compose exec -w /app php php bin/console doctrine:migrations:migrate --no-interaction

# Charger les fixtures de démonstration (structure, utilisateurs, dépôts, véhicules, abonnements, recettes, tournées)
docker compose exec -w /app php php bin/console doctrine:fixtures:load --no-interaction

# (Si le module d'indexation des recettes est présent) Indexer les recettes (tsvector + pgvector)
# docker compose exec -w /app php php bin/console app:recettes:indexer

# Vider le cache Symfony
docker compose exec -w /app php php bin/console cache:clear
```

L'application est ensuite accessible sur `http://localhost:${APP_PORT}` (par défaut http://localhost:8090).

---

## Configuration 2 : Mode production (image Docker construite par workflow CI/CD, sans build local)

Cette configuration utilise `compose.prod.yaml` et l'image préconstruite publiée sur **GitHub Container Registry** (`ghcr.io/asoo58/sae05:latest`) par le workflow `.github/workflows/docker-publish.yml` : **aucune directive `build:` ni aucun montage de fichiers sources locaux** n'est utilisé côté testeur.

L'image de production (stage `prod` du `Dockerfile`) embarque directement :
- l'ensemble du code source applicatif,
- les dépendances PHP installées dans l'image (`composer install --no-dev --optimize-autoloader --no-interaction`, donc `/app/vendor/autoload_runtime.php` est toujours présent),
- les assets compilés (`importmap:install`, `assets:install`, `asset-map:compile`),
- le cache Symfony préchauffé en environnement `prod` (`APP_ENV=prod`, `APP_DEBUG=0`).

### 1. Créer `.env` à partir de `.env.example`

Sous **Linux / macOS / Git Bash** :

```bash
cp .env.example .env
```

Sous **Windows PowerShell** :

```powershell
Copy-Item .env.example .env
```

Vérifiez si besoin les ports (`APP_PORT`, `DB_PORT`, etc.), les secrets (`APP_SECRET`, `POSTGRES_PASSWORD`, `JWT_PASSPHRASE`) et `APP_IMAGE=ghcr.io/asoo58/sae05:latest` (valeur par défaut).

> **Note GHCR** : le package `ghcr.io/asoo58/sae05` doit être en visibilité **Public** dans GitHub Packages pour permettre `docker compose -f compose.prod.yaml pull` sans authentification.

### 2. Télécharger l'image préconstruite et démarrer (sans `build`)

```bash
docker compose -f compose.prod.yaml pull
docker compose -f compose.prod.yaml up -d
```

Services optionnels en mode production :
- Avec **pgAdmin 4** : `docker compose -f compose.prod.yaml --profile tools up -d`
- Avec **OSRM** (si `./osrm-data/lorraine-latest.osrm` est préparé) : `docker compose -f compose.prod.yaml --profile osrm up -d`

### 3. Initialiser les clés JWT et la base de données

```bash
# Générer la paire de clés RSA pour l'API JWT (stockée dans le volume Docker persistant jwt_keys)
docker compose -f compose.prod.yaml exec -w /app php php bin/console lexik:jwt:generate-keypair --skip-if-exists

# Créer la base si besoin et appliquer les migrations Doctrine
docker compose -f compose.prod.yaml exec -w /app php php bin/console doctrine:database:create --if-not-exists
docker compose -f compose.prod.yaml exec -w /app php php bin/console doctrine:migrations:migrate --no-interaction
```

### 4. Charger les données de démonstration en production

> **Remarque** : l'image `prod` étant construite avec `--no-dev`, `doctrine/doctrine-fixtures-bundle` (`require-dev`) n'y est pas embarqué. Pour peupler la base en production, importez un script SQL via `psql` ou via **pgAdmin 4** (`--profile tools`) :
> ```bash
> docker compose -f compose.prod.yaml exec -T database psql -U "${POSTGRES_USER:-app_user}" -d "${POSTGRES_DB:-app_db}" < chemin/vers/jeu_de_donnees.sql
> ```
> *(Si la commande `app:recettes:indexer` est disponible sur la branche, exécutez ensuite `docker compose -f compose.prod.yaml exec -w /app php php bin/console app:recettes:indexer`.)*

---

## Accès, fonctionnalités et API REST

- **Modules web en accès libre** : les pages web (`/`, `/carte-livraison`, `/carte-livraison/carte`, `/carte-livraison/feuille-de-route`, `/contact`, `/mentions-legales`, `/documentation-api`) sont accessibles directement sans connexion.
- **API REST sécurisée par JWT** : seule l'API `/api/*` (hors `/api/login_check` et `/api/doc`) requiert un jeton JWT.

### URLs d'accès dynamiques

| Page / Service | URL (variable de port `.env`) | URL par défaut |
| --- | --- | --- |
| Accueil | `http://localhost:${APP_PORT}` | http://localhost:8090 |
| Planification des tournées | `http://localhost:${APP_PORT}/carte-livraison` | http://localhost:8090/carte-livraison |
| Carte des dépôts (consultation) | `http://localhost:${APP_PORT}/carte-livraison/carte` | http://localhost:8090/carte-livraison/carte |
| Feuille de route (aperçu & PDF Dompdf) | `http://localhost:${APP_PORT}/carte-livraison/feuille-de-route` | http://localhost:8090/carte-livraison/feuille-de-route |
| Formulaire de contact | `http://localhost:${APP_PORT}/contact` | http://localhost:8090/contact |
| Mentions légales | `http://localhost:${APP_PORT}/mentions-legales` | http://localhost:8090/mentions-legales |
| Documentation API (page intégrée) | `http://localhost:${APP_PORT}/documentation-api` | http://localhost:8090/documentation-api |
| Swagger UI (`nelmio/api-doc-bundle`) | `http://localhost:${APP_PORT}/api/doc` | http://localhost:8090/api/doc |
| Spécification OpenAPI (JSON) | `http://localhost:${APP_PORT}/api/doc.json` | http://localhost:8090/api/doc.json |
| pgAdmin 4 | `http://localhost:${APP_DB_ADMIN_PORT}` | http://localhost:8091 |
| Serveur OSRM | `http://localhost:${OSRM_PORT}` | http://localhost:5000 |
| Mailpit Web UI (dev `--profile mail`) | `http://localhost:${MAILER_UI_PORT}` | http://localhost:8025 |

### Authentification sur l'API REST (JWT)

1. Récupérez un jeton via `POST http://localhost:${APP_PORT}/api/login_check` (`Content-Type: application/json`) :
   ```json
   {
     "username": "prof@cocagne.fr",
     "password": "test"
   }
   ```
2. Copiez la valeur du champ `token`.
3. Dans Swagger UI (`http://localhost:${APP_PORT}/api/doc` ou `/documentation-api`), cliquez sur **Authorize** et saisissez le token (ou passez l'en-tête `Authorization: Bearer <token>`).

#### Identifiants de test API (chargés via `src/DataFixtures/AppFixtures.php`)

| Rôle | Email (`username`) | Mot de passe |
| --- | --- | --- |
| Administrateur (`ROLE_ADMIN`) | `prof@cocagne.fr` | `test` |
| Employé (`ROLE_USER`) | `employe@cocagne.fr` | `test` |
| Adhérent (`ROLE_USER`) | `client@cocagne.fr` | `test` |

---

## Commandes courantes et vérifications

```bash
# Valider la syntaxe et les ports des fichiers Compose
docker compose config
docker compose -f compose.prod.yaml config

# Arrêter les stacks
docker compose down
docker compose -f compose.prod.yaml down

# Tests PHPUnit et linters Symfony (mode dev)
docker compose exec -w /app php php bin/phpunit
docker compose exec -w /app php php bin/console lint:yaml config --parse-tags --env=test
docker compose exec -w /app php php bin/console lint:twig templates --env=test
docker compose exec -w /app php php bin/console lint:container --env=test
```

---

## Dépannage rapide

- **Erreur `vendor/autoload_runtime.php` ou `Dependencies are missing` en mode dev** : vérifiez que `docker compose exec -w /app php composer install` s'est bien terminé (ou consultez `docker compose logs php` pendant l'installation automatique au premier démarrage).
- **Collision de ports** : modifiez la variable de port concernée dans `.env` (`APP_PORT`, `DB_PORT`, `APP_DB_ADMIN_PORT`, `OSRM_PORT`, `MAILER_SMTP_PORT`, `MAILER_UI_PORT`) puis relancez `docker compose up -d` (ou `docker compose -f compose.prod.yaml up -d`).
- **Erreur PostgreSQL `FATAL: sorry, too many clients already`** : `max_connections=300` est configuré sur `database`. En cas de saturation, fermez les onglets pgAdmin inutilisés et redémarrez `database`.
- **Erreur `502` sur le calcul d'itinéraire / optimisation** : vérifiez que le conteneur `osrm` est démarré (`docker compose --profile local-routing up -d` en dev, ou `docker compose -f compose.prod.yaml --profile osrm up -d` en prod) avec les fichiers `./osrm-data/lorraine-latest.osrm*` générés.
