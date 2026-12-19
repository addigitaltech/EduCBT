#!/usr/bin/env bash
# Start-up for the staging container: set the port, migrate, create the first administrator
# once (optional), run the scheduler loop, then start Apache. No secrets are written to disk.
set -euo pipefail

cd /var/www/html
PORT="${PORT:-10000}"

if [ -z "${APP_KEY:-}" ]; then
  echo "APP_KEY is not set. Generate one with:  echo \"base64:\$(openssl rand -base64 32)\"" >&2
  exit 1
fi

# Point Apache at the port Render gave us.
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

artisan() { runuser -u www-data -- php artisan "$@"; }

artisan migrate --force --no-interaction

# First administrator: only when both values are provided, and only the first time
# (app:install refuses to run twice, so a restart is safe).
if [ -n "${STAGING_ADMIN_LOGIN:-}" ] && [ -n "${STAGING_ADMIN_PASSWORD:-}" ]; then
  artisan app:install --no-interaction \
    --login="${STAGING_ADMIN_LOGIN}" \
    --name="${STAGING_ADMIN_NAME:-Staging Administrator}" \
    --password="${STAGING_ADMIN_PASSWORD}" || true
fi

artisan storage:link --no-interaction >/dev/null 2>&1 || true

# Scheduler (also drains the database queue when QUEUE_VIA_SCHEDULER=true).
(
  while true; do
    artisan schedule:run --no-interaction >/dev/null 2>&1 || true
    sleep 60
  done
) &

exec apache2-foreground
