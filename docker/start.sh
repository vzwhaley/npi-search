#!/bin/sh
set -eu

# Compose waits for MySQL health before starting Laravel. Migrations are additive
# and run on each start so a new local environment needs no manual DB setup.
php artisan migrate --force
# Keep Compose's environment in the HTTP worker. Without --no-reload, Artisan
# discards it when a default .env file exists, losing the real key/DB settings.
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
