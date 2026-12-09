#!/bin/sh
set -eu

cd /var/www/html

# Only run database bootstrap and Laravel caching when starting the PHP-FPM server
if [ "${1:-}" = "php-fpm" ] && [ "${2:-}" != "-t" ]; then
    mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

    if [ "${DB_CONNECTION:-}" = "pgsql" ] || [ "${DB_CONNECTION:-}" = "mysql" ]; then
        echo "[packetflow] Waiting for ${DB_CONNECTION} database at ${DB_HOST:-127.0.0.1}:${DB_PORT:-5432}..."
        attempt=0
        max_attempts=30
        until php -r '
            $conn = getenv("DB_CONNECTION");
            $host = getenv("DB_HOST") ?: "127.0.0.1";
            $port = getenv("DB_PORT") ?: ($conn === "pgsql" ? "5432" : "3306");
            $db   = getenv("DB_DATABASE") ?: "packetflow";
            $user = getenv("DB_USERNAME") ?: "packetflow";
            $pass = getenv("DB_PASSWORD") ?: "";
            $dsn  = $conn === "pgsql"
                ? "pgsql:host={$host};port={$port};dbname={$db}"
                : "mysql:host={$host};port={$port};dbname={$db}";
            try {
                new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 2]);
                exit(0);
            } catch (Throwable $e) {
                exit(1);
            }
        '; do
            attempt=$((attempt + 1))
            if [ "$attempt" -ge "$max_attempts" ]; then
                echo "[packetflow] Database did not become ready after ${max_attempts} attempts." >&2
                exit 1
            fi
            sleep 1
        done
        echo "[packetflow] Database connection ready."
    fi

    if [ "${PACKETFLOW_AUTO_MIGRATE:-true}" = "true" ]; then
        php artisan migrate --force
    fi

    if [ "${PACKETFLOW_AUTO_SEED:-true}" = "true" ]; then
        levels_count=$(php -r '
            require "vendor/autoload.php";
            $app = require "bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            echo App\Models\Level::query()->count();
        ' 2>/dev/null || echo "0")

        if [ "${levels_count}" = "0" ]; then
            echo "[packetflow] Seeding initial verified levels..."
            php artisan db:seed --force
        fi
    fi

    if [ "${APP_ENV:-production}" = "production" ] && [ -n "${APP_KEY:-}" ]; then
        php artisan config:cache
        php artisan route:cache
        php artisan view:cache
    fi
fi

exec "$@"
