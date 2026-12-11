#!/bin/sh
# Runs on every container start, with Easypanel's environment variables in place.
set -e

php artisan config:cache
php artisan route:cache

# Creates missing tables. On the very first run it also creates the parents' account
# and prints its password once in these logs: keep it and change it in "Minha conta".
php artisan migrate --force
# Adds the party only when there is none, so it is safe on every start
php artisan db:seed --force

chown -R www-data:www-data storage bootstrap/cache

# Sends the WhatsApp messages queued from the panel, in the background, as the web server's user.
# Restarted whenever it exits (it stops itself every hour to free memory).
(
    while true; do
        su -s /bin/sh www-data -c "php artisan queue:work database --sleep=3 --tries=1 --timeout=150 --max-time=3600" || true
        sleep 2
    done
) &

exec apache2-foreground
