#!/bin/sh
# SMF PHP-WebUI container entrypoint: prepare volumes, never seed a default password.
set -eu

INSTALL_ROOT="${SMF_INSTALL_ROOT:-/opt/smf}"
CONFIG_DIR="${SMF_WEBUI_CONFIG_DIR:-/var/lib/smf/config}"
STATE_DIR="${SMF_WEBUI_STATE_DIR:-/var/lib/smf/state}"
PROVIDERS="${SMF_PROVIDERS_CONFIG:-${CONFIG_DIR}/providers.json}"
USERS="${SMF_WEBUI_USERS_FILE:-${CONFIG_DIR}/webui-users.json}"
EXAMPLE="${INSTALL_ROOT}/config/providers.example.json"

mkdir -p "${CONFIG_DIR}" "${STATE_DIR}"

if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data "${CONFIG_DIR}" "${STATE_DIR}" || true
    chmod 0750 "${CONFIG_DIR}" "${STATE_DIR}" || true
fi

if [ ! -f "${PROVIDERS}" ]; then
    if [ ! -f "${EXAMPLE}" ]; then
        echo "smf-entrypoint: missing providers example at ${EXAMPLE}" >&2
        exit 1
    fi
    cp "${EXAMPLE}" "${PROVIDERS}"
    if [ "$(id -u)" = "0" ]; then
        chown www-data:www-data "${PROVIDERS}" || true
    fi
    chmod 0600 "${PROVIDERS}" || true
    echo "smf-entrypoint: created ${PROVIDERS} from providers.example.json (all providers disabled)" >&2
fi

if [ ! -f "${USERS}" ]; then
    printf '%s\n' '{}' > "${USERS}"
    if [ "$(id -u)" = "0" ]; then
        chown www-data:www-data "${USERS}" || true
    fi
    chmod 0600 "${USERS}" || true
    echo "smf-entrypoint: created empty ${USERS}" >&2
    echo "smf-entrypoint: create an admin interactively, e.g.:" >&2
    echo "  bash:        printf '%s' 'secret' | docker compose exec -T php php /opt/smf/webui/setup/create-user.php admin admin" >&2
    echo "  PowerShell:  'secret' | docker compose exec -T php php /opt/smf/webui/setup/create-user.php admin admin" >&2
    echo "  (no default password is shipped in this image)" >&2
fi

# Ensure PHP workers see SMF_* (pool sets clear_env = no).
# database.json (Settings → Database / setup.sh --db) overrides SMF_WEBUI_DB_* when present.
export SMF_INSTALL_ROOT="${INSTALL_ROOT}"
export SMF_WEBUI_CONFIG_DIR="${CONFIG_DIR}"
export SMF_WEBUI_STATE_DIR="${STATE_DIR}"
export SMF_PROVIDERS_CONFIG="${PROVIDERS}"
export SMF_WEBUI_USERS_FILE="${USERS}"
export SMF_WEBUI_DB_DSN="${SMF_WEBUI_DB_DSN:-sqlite:${STATE_DIR}/webui.sqlite3}"
if [ -f "${CONFIG_DIR}/database.json" ]; then
    echo "smf-entrypoint: using ${CONFIG_DIR}/database.json for WebUI database target" >&2
fi

# Schema migrate before workers accept traffic (same contract as setup.sh first-request migrate).
if [ "${SMF_WEBUI_MIGRATE_ON_START:-1}" = "1" ]; then
    if [ "$(id -u)" = "0" ]; then
        su -s /bin/sh -c "php '${INSTALL_ROOT}/webui/bin/migrate.php'" www-data || {
            echo "smf-entrypoint: migrate failed" >&2
            exit 1
        }
    else
        php "${INSTALL_ROOT}/webui/bin/migrate.php" || {
            echo "smf-entrypoint: migrate failed" >&2
            exit 1
        }
    fi
fi

if [ "$#" -eq 0 ]; then
    set -- php-fpm -F
fi

exec docker-php-entrypoint "$@"
