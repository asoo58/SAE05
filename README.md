# SAÉ 05 — Réseau Cocagne

Projet universitaire réalisé dans le cadre de la SAÉ 05 (BUT Informatique).  
Application web développée sous **Symfony 7** et conteneurisée avec **Docker Compose** (serveur PHP 8.4, base de données PostgreSQL et interface pgAdmin / Adminer).

---

## Équipe de développement

- **Alyssia Frey**
- **Asya Elik**

---

## Fonctionnalités & Sujets couverts

- **Logistique des tournées (Sujet B) :** Outil de planification et d'optimisation des tournées selon les paniers à livrer, la capacité des dépôts et les camionnettes disponibles.
- **Carte des livraisons (Sujet B) :** Visualisation cartographique interactive et tracé dynamique des itinéraires de livraison en fonction des points de collecte sélectionnés.
- **Gestion des recettes (Sujet C) :** Module d'administration et de consultation de fiches recettes culinaires avec moteur de recherche textuel.
- **API REST Sécurisée :** Interface de programmation (CRUD) protégée par authentification JWT (JSON Web Token) et documentée dynamiquement via Swagger/OpenAPI.

---

## Stack technique

- **Langage / Framework :** PHP 8.4, Symfony 7, Twig
- **Sécurité & API :** LexikJWTAuthenticationBundle, NelmioApiDocBundle (Swagger)
- **Base de données :** PostgreSQL 16
- **Administration BDD :** pgAdmin 4 / Adminer (avec persistance des données)
- **Conteneurisation :** Docker & Docker Compose

---

## Démarrage rapide

### 1. Prérequis

- [Docker Desktop](https://www.docker.com/products/docker-desktop/) installé et démarré.
- [Git](https://git-scm.com/) installé.
- Les ports **8090** (application) et **5432** (PostgreSQL) libres.

---

### 2. Cloner le projet

```bash
git clone -b tournees https://github.com/asoo58/SAE05.git
cd SAE05
```

> La branche **`tournees`** contient la version à jour du projet. Si elle a été fusionnée dans `main`, le `-b tournees` n'est plus nécessaire.

### 3. Créer le fichier de configuration

```bash
cp .env.example .env
```

Sous Windows (PowerShell) :

```powershell
Copy-Item .env.example .env
```

Le fichier `.env` n'est pas versionné : chaque personne a le sien. Les valeurs fournies dans `.env.example` fonctionnent telles quelles avec le `compose.yaml` (base de données, port, secret applicatif, clés JWT).

### 4. Démarrer les conteneurs

```bash
docker compose up -d
```

La première fois, Docker construit l'image PHP : cela peut prendre quelques minutes. Seuls les conteneurs `php` et `database` démarrent ; l'application attend que PostgreSQL soit prêt avant de se lancer.

### 5. Installer les dépendances PHP

```bash
docker compose exec php composer install
```

Le dossier `vendor/` n'est pas versionné. Sans cette commande, l'application renvoie une erreur 500. Composer installe aussi les assets JavaScript (Stimulus, Turbo) via `importmap:install`.

### 6. Générer les clés JWT

```bash
docker compose exec php php bin/console lexik:jwt:generate-keypair
```

Les fichiers `config/jwt/private.pem` et `public.pem` sont des secrets : ils ne sont pas versionnés. La commande ne pose aucune question, car `JWT_PASSPHRASE` est vide dans `.env.example`.

### 7. Initialiser la base de données

```bash
# Créer la base de données si elle n'existe pas encore
docker compose exec php php bin/console doctrine:database:create --if-not-exists

# Appliquer les migrations de schéma
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
```

### 8. Charger les données de démonstration

```bash
docker compose exec php php bin/console doctrine:fixtures:load --group=demo --no-interaction
```

Les migrations créent le schéma mais **aucune donnée** : sans cette étape, il n'y a aucun compte pour se connecter. Le groupe `demo` charge un jeu complet (dépôts, véhicules, adhérents, tournées).

Comptes disponibles (mot de passe : `test`) :

| Compte | Email | Rôle |
|---|---|---|
| Administrateur | `prof@cocagne.fr` | `ROLE_ADMIN` |
| Employé | `employe@cocagne.fr` | `ROLE_USER` |
| Client | `client@cocagne.fr` | `ROLE_USER` |

### 9. Ouvrir l'application

Rendez-vous sur **http://localhost:8090** et connectez-vous avec `prof@cocagne.fr` / `test`.

---

## Accès aux services

- **Application web :** http://localhost:8090
- **Documentation API (Swagger) :** http://localhost:8090/api/doc
- **Page Documentation :** http://localhost:8090/documentation-api
- **pgAdmin :** http://localhost:8091 — uniquement si le profil `db-tools` est démarré

### Services optionnels (profils Docker Compose)

| Profil | Service | Commande |
|---|---|---|
| `db-tools` | pgAdmin, port 8091 | `docker compose --profile db-tools up -d` |
| `local-routing` | Serveur OSRM local, port 5000 | `docker compose --profile local-routing up -d` |
| `mail` | Mailpit, interface 8025 | `docker compose --profile mail up -d` |

Par défaut, le calcul d'itinéraire utilise le serveur OSRM public défini par `OSRM_URL` dans `.env` (`https://router.project-osrm.org`). Le profil `local-routing` ne sert que si l'on veut un serveur OSRM local : il faut alors fournir le fichier `osrm-data/lorraine-latest.osrm` et mettre `OSRM_URL=http://osrm:5000`.

### Dépannage

- **Erreur 500 au premier lancement :** vérifier que `.env` existe et que `composer install` a été exécuté.
- **`Environment variable not found: OSRM_URL` :** le `.env` a été créé avant l'ajout de la variable ; refaire `cp .env.example .env` ou ajouter `OSRM_URL=https://router.project-osrm.org`.
- **Connexion impossible :** vérifier que `doctrine:fixtures:load --group=demo` a bien été lancé.
- **Voir les logs :** `docker compose logs -f php`
- **Vider le cache :** `docker compose exec php php bin/console cache:clear`


## Utilisation de l'API

L'API est sécurisée par **JWT (JSON Web Token)**.  
Avant de pouvoir interroger les différentes routes CRUD (`/api/...`), il est nécessaire de générer un token d'authentification.

### 1. Générer un token JWT

#### Option 1 : Avec Postman

Envoyez une requête `POST` sur la route d'authentification :

- **Endpoint :** `POST http://localhost:8090/api/login_check`
- **En-tête :** `Content-Type: application/json`
- **Corps de la requête (JSON) :**

```json
{
  "username": "prof@cocagne.fr",
  "password": "test"
}
```

#### Option 2 : Directement sur le site

Allez dans la section **Authentification** sur la documentation de l'API et générez un token avec les identifiants ci-dessus.

Dans les deux cas, la réponse renvoie un objet JSON contenant votre `token`.

### 2. S'authentifier sur Swagger

1. Ouvrez la documentation interactive : [http://localhost:8090/documentation-api](http://localhost:8090/documentation-api).
2. Cliquez sur le bouton **Authorize** (en haut à droite).
3. Collez le token récupéré à l'étape précédente et validez.
4. Vous pouvez maintenant tester l'ensemble des routes protégées de l'API directement depuis l'interface.

### 3. Utilisation via un client externe (Postman, Insomnia, cURL)

Pour chaque appel vers une route protégée, ajoutez l'en-tête HTTP suivant :

```http
Authorization: Bearer <votre_token_jwt>
```