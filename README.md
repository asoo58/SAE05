# SAÉ 5 — Les Jardins de Cocagne

Application web développée avec **Symfony 8.1** (**PHP 8.4**), **PostgreSQL 16** avec l'extension **`pgvector`** et conteneurisée avec **Docker Compose**.

## Équipe

- **Alyssia Frey**
- **Asya Elik**

---

## Stack technique et services Docker (`compose.yaml`)

| Service Docker | Image / Build | Rôle | Port par défaut |
| --- | --- | --- | --- |
| `php` | `Dockerfile` (`php:8.4-cli-alpine`) | Application **Symfony 8.1** servie sur le port interne `8080` | `${APP_PORT}` (`8090`) |
| `database` | `pgvector/pgvector:pg16` | Base de données **PostgreSQL 16** avec recherche vectorielle `pgvector` | `${DB_PORT}` (`5432`) |
| `db_admin` | `dpage/pgadmin4:latest` | Interface web **pgAdmin 4** pour administrer la base PostgreSQL | `${APP_DB_ADMIN_PORT}` (`8091`) |
| `osrm` | `ghcr.io/project-osrm/osrm-backend` | Moteur de routage **OSRM** (`sae05_osrm`, volume `./osrm-data:/data`, fichier `lorraine-latest.osrm`) | `5000` |

> `compose.override.yaml` ajoute également un service `mailer` (`axllent/mailpit`) pour la capture locale des e-mails en développement.

---

## Prérequis

- [Git](https://git-scm.com/)
- [Docker](https://www.docker.com/) et **Docker Compose** (démarré)

---

## Installation et démarrage pas à pas

### 1. Cloner le dépôt

```bash
git clone https://github.com/asoo58/SAE05.git
cd SAE05
```

### 2. Configurer l'environnement (`.env` / `.env.local`)

Copiez le modèle d'environnement `.env.example` vers `.env` (vous pouvez également utiliser `.env.local` pour surcharger les valeurs localement sans modifier `.env`) :

```bash
cp .env.example .env
```

Vérifiez ou adaptez les ports et identifiants dans `.env` (valeurs par défaut de `.env.example`) :

```dotenv
APP_NAME=cocagne-app
APP_PORT=8090
APP_DB_ADMIN_PORT=8091
DB_PORT=5432

POSTGRES_EMAIL=admin@example.com
POSTGRES_USER=app_user
POSTGRES_PASSWORD=change_this_password
POSTGRES_DB=app_db
POSTGRES_HOST=database
```

Ajoutez ensuite dans `.env` (ou `.env.local`) les variables nécessaires au service de routage OSRM et à l'authentification JWT (`lexik/jwt-authentication-bundle`), absentes de `.env.example` :

```dotenv
OSRM_URL=http://osrm:5000

JWT_SECRET_KEY=%kernel.project_dir%/config/jwt/private.pem
JWT_PUBLIC_KEY=%kernel.project_dir%/config/jwt/public.pem
JWT_PASSPHRASE=votre_passphrase_jwt_secrete
```

### 3. Démarrer les conteneurs Docker

#### Option A — Démarrage complet (avec le routage OSRM)

Le dossier `osrm-data/` étant ignoré par Git, il faut préparer une première fois le graphe routier `lorraine-latest.osrm` (algorithme MLD) pour le service `osrm` :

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

Si le fichier `./osrm-data/lorraine-latest.osrm` n'est pas présent sur la machine de test, démarrez uniquement l'application, la base de données et pgAdmin :

```bash
docker compose up -d --build php database db_admin
```

*(Toutes les fonctionnalités fonctionnent normalement, à l'exception du calcul et de l'optimisation d'itinéraires routiers OSRM sur la carte de livraison.)*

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

### 6. Charger les données de test, indexer les recettes et vider le cache

Chargez les données de démonstration via les fixtures Doctrine (ou exécutez votre script SQL de jeu de données directement depuis **pgAdmin 4** sur `http://localhost:8091`) :

```bash
# Charger les fixtures Doctrine (structure, utilisateurs, dépôts, véhicules, abonnements, recettes, tournées)
docker compose exec php php bin/console doctrine:fixtures:load --no-interaction

# Calculer et mettre à jour les index de recherche des recettes (tsvector + pgvector 768 dimensions)
docker compose exec php php bin/console app:recettes:indexer

# Vider le cache Symfony
docker compose exec php php bin/console cache:clear
```

---

## Fonctionnalités et accès

### URLs d'accès (avec les ports par défaut)

| Page / Service | URL |
| --- | --- |
| Accueil | http://localhost:8090 |
| Carte de livraison interactive | http://localhost:8090/carte-livraison |
| Module Recettes | http://localhost:8090/recettes |
| Formulaire de contact | http://localhost:8090/contact |
| Mentions légales | http://localhost:8090/mentions-legales |
| Documentation API (page intégrée) | http://localhost:8090/documentation-api |
| Swagger UI (`nelmio/api-doc-bundle`) | http://localhost:8090/api/doc |
| Spécification OpenAPI (JSON) | http://localhost:8090/api/doc.json |
| pgAdmin 4 | http://localhost:8091 *(port défini par `APP_DB_ADMIN_PORT`)* |
| Serveur OSRM | http://localhost:5000 |

### Aperçu des modules

- **Accueil et pages institutionnelles** (`/`, `/contact`, `/mentions-legales`) : présentation de la plateforme et prise de contact.
- **Carte de livraison interactive** (`/carte-livraison`) :
  - Visualisation cartographique des dépôts et des tournées avec **Leaflet**.
  - Calcul d'itinéraire routier via **OSRM** (`/carte-livraison/calculer-itineraire`).
  - Optimisation automatique de l'ordre des dépôts (glouton plus proche voisin + amélioration locale 2-opt via `/carte-livraison/optimiser`).
  - Prévisualisation de la feuille de route (`/carte-livraison/feuille-de-route`) et téléchargement en **PDF** via **Dompdf** (`/carte-livraison/feuille-de-route/telecharger`).
- **Module Recettes** (`/recettes`) :
  - CRUD complet (`/recettes/nouvelle`, `/recettes/{id}`, `/recettes/{id}/modifier`, `/recettes/{id}/supprimer`).
  - Recherche combinée textuelle PostgreSQL (`tsvector`) et sémantique (`pgvector`, vecteurs de **768 dimensions**), alimentée par `php bin/console app:recettes:indexer`.
  - Filtrage par panier / produit et par saison.
  - Partage national des recettes entre structures.
  - Checklist interactive d'ingrédients et ajustement dynamique des quantités selon le nombre de personnes.
- **API REST & Documentation** (`/api/...`, `/api/doc`, `/documentation-api`) :
  - Documentation interactive générée avec **`nelmio/api-doc-bundle`**.
  - Toutes les routes `/api/*` (hors `/api/login_check` et `/api/doc`) sont sécurisées par **JWT**.
- **Fiches ADR & documentation projet** :
  - Décisions d'architecture documentées dans `document/fiche_adr/` (`adr01.md` à `adr09.md`).
  - Compte-rendu API disponible dans `document/compte_rendu_api.md`.

### Authentification sur l'API REST (JWT)

1. Récupérez un jeton via `POST http://localhost:8090/api/login_check` (`Content-Type: application/json`) :
   ```json
   {
     "username": "prof@cocagne.fr",
     "password": "test"
   }
   ```
2. Copiez la valeur du champ `token`.
3. Dans Swagger UI (`http://localhost:8090/api/doc` ou `/documentation-api`), cliquez sur **Authorize** et saisissez le token (ou passez l'en-tête `Authorization: Bearer <token>` dans votre client HTTP).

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

Connectez-vous sur `http://localhost:8091` avec les valeurs `POSTGRES_EMAIL` et `POSTGRES_PASSWORD` définies dans votre fichier `.env` (par défaut dans `.env.example` : `admin@example.com` / `change_this_password`). Pour enregistrer le serveur PostgreSQL dans pgAdmin, utilisez l'hôte `database`, le port `5432` et les identifiants `POSTGRES_USER` / `POSTGRES_PASSWORD`.

---

## Commandes courantes et tests

```bash
# Démarrer / arrêter les conteneurs
docker compose up -d
docker compose down

# Lancer la suite de tests PHPUnit
docker compose exec php php bin/phpunit

# Contrôles de syntaxe Symfony
docker compose exec php php bin/console lint:yaml config --parse-tags --env=test
docker compose exec php php bin/console lint:twig templates --env=test
docker compose exec php php bin/console lint:container --env=test
```

---

## Dépannage rapide

### Erreur PostgreSQL `FATAL: sorry, too many clients already`

Ce blocage survient fréquemment lorsque plusieurs onglets ou requêtes restent ouverts dans **pgAdmin 4** en parallèle des connexions Symfony :

1. Fermez les onglets et sessions inutilisés dans pgAdmin 4 (ou redémarrez le conteneur `database` : `docker compose restart database`).
2. Si besoin, augmentez `max_connections` côté PostgreSQL (par exemple en ajoutant `command: postgres -c max_connections=200` au service `database` dans `compose.yaml`, puis `docker compose up -d database`).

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

- Soit générez les fichiers OSRM avec les commandes de l'[étape 3 (Option A)](#option-a--démarrage-complet-avec-le-routage-osrm).
- Soit démarrez uniquement les autres services sans OSRM :
  ```bash
  docker compose up -d php database db_admin
  ```
