#!/bin/sh
set -e

# En mode développement, le montage de volume (./:/app) masque le contenu initial de /app.
# Si .env est absent, on le crée depuis .env.example pour éviter un échec de Symfony Dotenv.
if [ ! -f /app/.env ] && [ -f /app/.env.example ]; then
    echo "[dev-entrypoint] .env absent : copie automatique depuis .env.example..."
    cp /app/.env.example /app/.env
fi

# Si vendor/autoload_runtime.php est absent (premier démarrage après git clone),
# on installe automatiquement les dépendances Composer avant de lancer le serveur PHP.
if [ ! -f /app/vendor/autoload_runtime.php ]; then
    echo "[dev-entrypoint] vendor/ absent : exécution automatique de composer install..."
    composer install --no-interaction --prefer-dist
fi

exec "$@"
