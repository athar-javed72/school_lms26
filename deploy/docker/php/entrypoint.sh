#!/usr/bin/env sh
set -eu

ROLE="${1:-${CONTAINER_ROLE:-web}}"

sync_shared_public() {
    if [ -n "${DARSORA_SHARED_PUBLIC_DIR:-}" ] && [ -d "${DARSORA_SHARED_PUBLIC_DIR}" ]; then
        cp -a /var/www/html/public/. "${DARSORA_SHARED_PUBLIC_DIR}/"
    fi
}

optimize_if_non_local() {
    if [ "${APP_ENV:-production}" != "local" ]; then
        php artisan optimize
    fi
}

case "${ROLE}" in
    web)
        sync_shared_public
        optimize_if_non_local
        exec php-fpm
        ;;
    worker)
        optimize_if_non_local
        exec php artisan horizon
        ;;
    scheduler)
        exec php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac
