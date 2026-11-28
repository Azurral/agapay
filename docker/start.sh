#!/bin/sh
# AGAPAY cloud copy: prepare, then run the scheduler (daily backups) next to Apache.
set -e
cd /var/www/html

# Apache's default listen port would clash with the host's ${PORT}.
sed -i 's/^Listen 80$//' /etc/apache2/ports.conf
# Exactly one Apache process model (prefork, which mod_php needs); some hosts otherwise fail with
# "AH00534: More than one MPM loaded".
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
[ -e /etc/apache2/mods-enabled/mpm_prefork.load ] || a2enmod mpm_prefork >/dev/null

# A persistent volume mounted on storage/ starts empty: recreate the folders Laravel needs.
mkdir -p storage/app/private storage/app/backups storage/app/backup-temp storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage bootstrap/cache

# The database service may still be starting (e.g. a fresh deploy): retry for up to 2 minutes.
tries=0
until php artisan migrate --force; do
    tries=$((tries + 1))
    if [ "$tries" -ge 40 ]; then echo "AGAPAY: the database is not reachable; check the DB_* settings." >&2; exit 1; fi
    echo "AGAPAY: waiting for the database ($tries)..."
    sleep 3
done
# Demo copies only: AGAPAY_RESET_DEMO=true (with AGAPAY_SAMPLE_DATA=true) wipes the demo database and loads the sample
# records again, e.g. after a first load that was interrupted. Set it once, deploy, then delete the variable.
if [ "${AGAPAY_SAMPLE_DATA:-false}" = "true" ] && [ "${AGAPAY_RESET_DEMO:-false}" = "true" ]; then
    echo "AGAPAY: resetting the demo database (AGAPAY_RESET_DEMO=true)."
    php artisan migrate:fresh --force
fi
# First start of a demo copy (AGAPAY_SAMPLE_DATA=true): load the sample records and the test accounts once.
# A real copy instead creates its Administrator once from the host's shell: php artisan agapay:install
# AGAPAY_DEMO_MODE=story (panel, Dec 4): every office's test account and the reference data but no farmers, so the
# demo is told from the start (upload DA's masterlist, then requests, claiming, receipts, reports).
if [ "${AGAPAY_SAMPLE_DATA:-false}" = "true" ] && ! php artisan agapay:install --status >/dev/null 2>&1; then
    if [ "${AGAPAY_DEMO_MODE:-full}" = "story" ]; then
        php artisan agapay:install --story
    else
        php artisan agapay:install --sample-data
    fi
fi
# Demo copies installed before an account was added to the seeder (e.g. the DA, APCO, LGU and Barangay offices) get it
# on the next start; every test account keeps the usual test password. Never fatal.
if [ "${AGAPAY_SAMPLE_DATA:-false}" = "true" ]; then
    php artisan db:seed --class='Database\Seeders\UserSeeder' --force || echo "AGAPAY: test accounts skipped."
fi
# Full demo copies: farm locations for the photo GPS check, made-up farmers up to AGAPAY_DEMO_FARMERS (default 1,000,
# so the panel sees a full office; only the missing ones are added), and sample requests and receipts at every step
# between offices. Never fatal: the website must start even if the demo extras cannot be added.
if [ "${AGAPAY_SAMPLE_DATA:-false}" = "true" ] && [ "${AGAPAY_DEMO_MODE:-full}" != "story" ]; then
    php artisan agapay:demo-farm-locations --force || echo "AGAPAY: demo farm locations skipped."
    php artisan agapay:demo-data --force --count="${AGAPAY_DEMO_FARMERS:-1000}" || echo "AGAPAY: demo farmers skipped."
    php artisan agapay:demo-process --force || echo "AGAPAY: demo process skipped."
fi
php artisan config:cache
php artisan route:cache
php artisan view:cache

# The scheduler runs as www-data so backup files belong to the web server.
su -s /bin/sh www-data -c "php artisan schedule:work" &

exec apache2-foreground
