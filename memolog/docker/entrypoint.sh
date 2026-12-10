#!/bin/sh
set -e
PORT="${PORT:-8080}"

# --- Apache serves public/ on the port the platform gives us ---
echo "Listen ${PORT}" > /etc/apache2/ports.conf
cat > /etc/apache2/sites-available/000-default.conf <<CONF
<VirtualHost *:${PORT}>
    DocumentRoot /var/www/html/public
    <Directory /var/www/html/public>
        Options -Indexes
        AllowOverride None
        Require all granted
    </Directory>
    ErrorLog /dev/stderr
    CustomLog /dev/stdout combined
</VirtualHost>
CONF

run_psql() {
    if [ -n "${DATABASE_URL:-}" ]; then psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -q "$@"; else psql -v ON_ERROR_STOP=1 -q "$@"; fi
}

# Same order as README section 5. All migrations are idempotent.
MIGRATIONS="migration_smart_workspace migration_workspace_overhaul migration_service_area migration_customer_portal_v3 migration_customer_v3_1 migration_v4_overhaul migration_v4_1_realtime migration_v4_2_simplified_tx migration_v4_3_inbox_cleanup migration_v4_4_past_order_archive migration_v5_store_catalog migration_v5_1_audit_integrity"

apply_migrations() {
    for m in $MIGRATIONS; do
        echo "[memolog] applying $m"
        run_psql -f "/var/www/html/database/$m.sql" || echo "[memolog] WARNING: $m failed"
    done
}

if [ -n "${DATABASE_URL:-}" ] || [ -n "${PGHOST:-}" ]; then
    echo "[memolog] Waiting for database..."
    ready=0
    for i in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15; do
        if run_psql -tAc "SELECT 1" >/dev/null 2>&1; then ready=1; break; fi
        sleep 2
    done

    if [ "$ready" = "1" ]; then
        HAS_USERS="$(run_psql -tAc "SELECT to_regclass('public.users') IS NOT NULL")"
        if [ "$HAS_USERS" != "t" ]; then
            echo "[memolog] Empty database: creating schema, seed data and migrations..."
            run_psql -f /var/www/html/database/schema.sql
            run_psql -f /var/www/html/database/seed.sql
            apply_migrations
            if [ "${SEED_ESTABLISHMENTS:-1}" != "0" ]; then
                run_psql -f /var/www/html/database/seed_establishments.sql || echo "[memolog] WARNING: seed_establishments failed"
            fi
            if [ -n "${ADMIN_INITIAL_PASSWORD:-}" ]; then
                echo "[memolog] Setting administrator password from ADMIN_INITIAL_PASSWORD..."
                HASH="$(php -r 'echo password_hash(getenv("ADMIN_INITIAL_PASSWORD"), PASSWORD_BCRYPT);')"
                echo "UPDATE users SET password_hash = :'h' WHERE email = 'admin@memolog.local';" | run_psql -v h="$HASH"
            fi
        else
            echo "[memolog] Database already initialised."
            if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then apply_migrations; fi
        fi
    else
        echo "[memolog] WARNING: database not reachable; starting anyway."
    fi
else
    echo "[memolog] No DATABASE_URL/PGHOST set; skipping database bootstrap."
fi

mkdir -p /var/www/html/storage/map_cache
chown -R www-data:www-data /var/www/html/storage 2>/dev/null || true
exec apache2-foreground
