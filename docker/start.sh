#!/bin/sh
set -e
cd /app

# Uploaded images live on a Railway volume mounted at storage/app/public;
# make sure the layout and the public/storage symlink exist on every boot.
mkdir -p storage/app/public storage/framework/cache storage/framework/sessions \
         storage/framework/views storage/logs
php artisan storage:link --force >/dev/null 2>&1 || true

# MySQL may still be booting (or restarting) when this container starts. The
# check never writes, and each try is cut off so a stuck disk can't hang it.
i=0
until timeout 10 php artisan app:database-ready >/dev/null 2>&1; do
  i=$((i + 1))
  [ "$i" -ge 30 ] && { echo "Database not reachable after 30 tries" >&2; exit 1; }
  echo "Waiting for database..."
  sleep 2
done

# Single replica, so migrating on boot is safe and doesn't depend on
# Railway's pre-deploy hook.
php artisan migrate --force

# Roles, permissions, category catalog and plans: a fresh database can't take
# a single registration without them. Only adds what's missing, so it never
# undoes changes made in the admin area.
php artisan app:seed-reference-data

# Realtime: Reverb listens on localhost only and Caddy proxies /app to it, so
# browsers reach it on the app's own domain and port. Laravel publishes to it
# over localhost too; default those settings so Railway only needs
# BROADCAST_CONNECTION=reverb plus REVERB_APP_ID / _KEY / _SECRET.
export REVERB_SERVER_PORT="${REVERB_SERVER_PORT:-8081}"
export REVERB_HOST="${REVERB_HOST:-127.0.0.1}"
export REVERB_PORT="${REVERB_PORT:-$REVERB_SERVER_PORT}"
export REVERB_SCHEME="${REVERB_SCHEME:-http}"

php artisan optimize

# Background workers: queued notifications and the scheduler
# (sessions:close-idle, stock:reset-daily). Restart them if they exit, e.g.
# when the database drops out for a moment.
keep_running() {
  while true; do
    "$@" || true
    echo "'$*' exited, restarting in 5s" >&2
    sleep 5
  done
}
keep_running php artisan queue:work --sleep=3 --tries=3 --max-time=3600 &
keep_running php artisan schedule:work &
if [ "$BROADCAST_CONNECTION" = "reverb" ]; then
  keep_running php artisan reverb:start --host=127.0.0.1 --port="$REVERB_SERVER_PORT" &
fi

exec frankenphp run --config /etc/frankenphp/Caddyfile
