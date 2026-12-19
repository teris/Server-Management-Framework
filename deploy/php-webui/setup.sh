#!/usr/bin/env bash
# SMF PHP-WebUI production setup for Debian/Ubuntu.
# Usage: sudo ./deploy/php-webui/setup.sh [options]
# Never pass passwords as argv; use STDIN or SMF_SETUP_ADMIN_PASSWORD (not logged).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DEFAULT_SOURCE="$(cd "${SCRIPT_DIR}/../.." && pwd)"

SOURCE="${DEFAULT_SOURCE}"
INSTALL_ROOT="/opt/smf-5.2.0"
DATA_ROOT="/var/lib/smf"
LOG_ROOT="/var/log/smf"
HOSTNAME_VALUE="$(hostname -f 2>/dev/null || hostname)"
ADMIN_USER="admin"
PHP_SERIES=""
FORCE=0
DRY_RUN=0
SKIP_PACKAGES=0
SKIP_SERVICES=0
WITH_MYSQL=0
WITH_PGSQL=0
DB_DRIVER="sqlite"
DB_HOST="127.0.0.1"
DB_PORT=""
DB_NAME="smf"
DB_USER="smf"
DB_PASSWORD=""
DEV_MODE=0
CREATE_ADMIN=1
COMPOSER=0

usage() {
  cat <<'EOF'
SMF PHP-WebUI setup (Debian/Ubuntu, production-focused)

Options:
  --source PATH       Framework tree (default: repository Version 5.2.0 root)
  --install-root PATH Release root (default: /opt/smf-5.2.0)
  --data-root PATH    Private data (default: /var/lib/smf)
  --hostname NAME     Nginx server_name (default: system hostname)
  --admin-user NAME   Initial admin username (default: admin)
  --php 8.3|8.4|8.5   Prefer this PHP series (default: detect)
  --db sqlite|mysql|pgsql   WebUI database driver (default: sqlite)
  --db-host HOST      MySQL/PostgreSQL host (default: 127.0.0.1)
  --db-port PORT      Port (default: 3306 mysql / 5432 pgsql)
  --db-name NAME      Database name (default: smf)
  --db-user NAME      Database user (default: smf)
  --with-mysql        Install php-mysql (implied by --db mysql)
  --with-pgsql        Install php-pgsql (implied by --db pgsql)
  --composer          Install composer (usually not required)
  --force             Replace providers.json / overwrite site configs / recreate admin
  --skip-packages     Do not apt-get install
  --skip-services     Do not enable/reload nginx and php-fpm
  --no-admin          Do not create/update an admin user
  --dev               Print php -S notes; still installs packages unless skipped
  --dry-run           Print plan only (no changes)
  -h, --help          Show this help

Admin password: prompt, or pipe STDIN, or set SMF_SETUP_ADMIN_PASSWORD (never argv).
DB password for mysql/pgsql: SMF_SETUP_DB_PASSWORD (never argv) or interactive prompt.
EOF
}

log() { printf '%s\n' "$*"; }
warn() { printf 'WARNING: %s\n' "$*" >&2; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
run() {
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ %s\n' "$*"
    return 0
  fi
  "$@"
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --source) SOURCE="$2"; shift 2 ;;
    --install-root) INSTALL_ROOT="$2"; shift 2 ;;
    --data-root) DATA_ROOT="$2"; shift 2 ;;
    --hostname) HOSTNAME_VALUE="$2"; shift 2 ;;
    --admin-user) ADMIN_USER="$2"; shift 2 ;;
    --php) PHP_SERIES="$2"; shift 2 ;;
    --db) DB_DRIVER="$2"; shift 2 ;;
    --db-host) DB_HOST="$2"; shift 2 ;;
    --db-port) DB_PORT="$2"; shift 2 ;;
    --db-name) DB_NAME="$2"; shift 2 ;;
    --db-user) DB_USER="$2"; shift 2 ;;
    --with-mysql) WITH_MYSQL=1; shift ;;
    --with-pgsql) WITH_PGSQL=1; shift ;;
    --composer) COMPOSER=1; shift ;;
    --force) FORCE=1; shift ;;
    --skip-packages) SKIP_PACKAGES=1; shift ;;
    --skip-services) SKIP_SERVICES=1; shift ;;
    --no-admin) CREATE_ADMIN=0; shift ;;
    --dev) DEV_MODE=1; shift ;;
    --dry-run) DRY_RUN=1; shift ;;
    -h|--help) usage; exit 0 ;;
    *) die "Unknown option: $1" ;;
  esac
done

[[ -d "${SOURCE}/webui/public" && -f "${SOURCE}/config/providers.example.json" ]] \
  || die "SOURCE must be an SMF tree with webui/public and config/providers.example.json (${SOURCE})"

if [[ "${DRY_RUN}" -eq 0 ]]; then
  [[ "$(id -u)" -eq 0 ]] || die "Run as root (or use --dry-run to preview)."
fi

detect_php_series() {
  local candidate
  for candidate in 8.4 8.5 8.3; do
    if command -v "php${candidate}" >/dev/null 2>&1 || apt-cache show "php${candidate}-fpm" >/dev/null 2>&1; then
      printf '%s' "${candidate}"
      return 0
    fi
  done
  if command -v php >/dev/null 2>&1; then
    php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'
    return 0
  fi
  printf '8.4'
}

if [[ -z "${PHP_SERIES}" ]]; then
  PHP_SERIES="$(detect_php_series)"
fi
case "${PHP_SERIES}" in
  8.3|8.4|8.5) ;;
  8.6) warn "PHP 8.6 is prepared in the app but may lack distro packages; continuing with series ${PHP_SERIES}." ;;
  *) die "Unsupported --php value: ${PHP_SERIES} (use 8.3, 8.4 or 8.5)" ;;
esac

case "${DB_DRIVER}" in
  sqlite) ;;
  mysql)
    WITH_MYSQL=1
    [[ -n "${DB_PORT}" ]] || DB_PORT="3306"
    ;;
  pgsql|postgres|postgresql)
    DB_DRIVER="pgsql"
    WITH_PGSQL=1
    [[ -n "${DB_PORT}" ]] || DB_PORT="5432"
    ;;
  *) die "Unsupported --db value: ${DB_DRIVER} (use sqlite, mysql or pgsql)" ;;
esac
if [[ "${DB_DRIVER}" != "sqlite" ]]; then
  if [[ -n "${SMF_SETUP_DB_PASSWORD:-}" ]]; then
    DB_PASSWORD="${SMF_SETUP_DB_PASSWORD}"
  elif [[ "${DRY_RUN}" -eq 0 && -t 0 ]]; then
    printf 'Database password for %s@%s/%s: ' "${DB_USER}" "${DB_HOST}" "${DB_NAME}" >&2
    # shellcheck disable=SC2162
    read -r -s DB_PASSWORD
    printf '\n' >&2
  elif [[ "${DRY_RUN}" -eq 0 ]]; then
    die "Set SMF_SETUP_DB_PASSWORD for non-interactive mysql/pgsql setup"
  fi
fi

RELEASE_ID="$(
  if command -v git >/dev/null 2>&1 && git -C "${SOURCE}" rev-parse --short HEAD >/dev/null 2>&1; then
    git -C "${SOURCE}" rev-parse --short=12 HEAD
  else
    date -u +%Y%m%dT%H%M%SZ
  fi
)"
RELEASE_DIR="${INSTALL_ROOT}/releases/${RELEASE_ID}"
CURRENT_LINK="${INSTALL_ROOT}/current"
CONFIG_DIR="${DATA_ROOT}/config"
STATE_DIR="${DATA_ROOT}/state"
PROVIDERS_FILE="${CONFIG_DIR}/providers.json"
USERS_FILE="${CONFIG_DIR}/webui-users.json"
NGINX_SITE="/etc/nginx/sites-available/smf.conf"
FPM_POOL="/etc/php/${PHP_SERIES}/fpm/pool.d/smf.conf"
ENV_FILE="/etc/smf/webui.env"

log "=== SMF PHP-WebUI setup ==="
log "source:        ${SOURCE}"
log "install-root:  ${INSTALL_ROOT}"
log "release:       ${RELEASE_DIR}"
log "data:          ${DATA_ROOT}"
log "hostname:      ${HOSTNAME_VALUE}"
log "php series:    ${PHP_SERIES}"
log "database:      ${DB_DRIVER}"
log "dry-run:       ${DRY_RUN}"
log "dev notes:     ${DEV_MODE}"

require_cmd() {
  command -v "$1" >/dev/null 2>&1 || die "Missing command: $1"
}

package_list() {
  local packages=(
    nginx
    curl
    ca-certificates
    rsync
    "php${PHP_SERIES}-fpm"
    "php${PHP_SERIES}-cli"
    "php${PHP_SERIES}-curl"
    "php${PHP_SERIES}-soap"
    "php${PHP_SERIES}-mbstring"
    "php${PHP_SERIES}-xml"
    "php${PHP_SERIES}-sqlite3"
  )
  [[ "${WITH_MYSQL}" -eq 1 ]] && packages+=("php${PHP_SERIES}-mysql")
  [[ "${WITH_PGSQL}" -eq 1 ]] && packages+=("php${PHP_SERIES}-pgsql")
  [[ "${COMPOSER}" -eq 1 ]] && packages+=(composer)
  printf '%s\n' "${packages[@]}"
}

report_missing_packages() {
  local pkg missing=()
  while IFS= read -r pkg; do
    [[ -z "${pkg}" ]] && continue
    if ! dpkg-query -W -f='${Status}' "${pkg}" 2>/dev/null | grep -q 'install ok installed'; then
      missing+=("${pkg}")
    fi
  done < <(package_list)
  if [[ "${#missing[@]}" -gt 0 ]]; then
    log "Missing packages (will install unless --skip-packages): ${missing[*]}"
  else
    log "Required packages already installed."
  fi
}

check_prereqs() {
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    log "Prerequisite check (dry-run): root not required; packages will be listed only."
    log "Planned packages:"
    package_list | sed 's/^/  - /'
    return 0
  fi
  require_cmd apt-get
  require_cmd sed
  require_cmd systemctl
  if ! command -v dpkg-query >/dev/null 2>&1; then
    die "dpkg-query missing; this installer targets Debian/Ubuntu."
  fi
  report_missing_packages
  local php_bin="php${PHP_SERIES}"
  if command -v "${php_bin}" >/dev/null 2>&1; then
    local ver
    ver="$("${php_bin}" -r 'echo PHP_VERSION;')"
    log "Detected ${php_bin} (${ver})"
  else
    log "PHP ${PHP_SERIES} binary not installed yet (will be provided by packages)."
  fi
}

install_packages() {
  [[ "${SKIP_PACKAGES}" -eq 1 ]] && { log "Skipping package install."; return 0; }
  local packages=()
  mapfile -t packages < <(package_list)
  log "Installing packages: ${packages[*]}"
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y %s\n' "${packages[*]}"
    return 0
  fi
  apt-get update
  DEBIAN_FRONTEND=noninteractive apt-get install -y "${packages[@]}"
}

ensure_user_and_dirs() {
  log "Ensuring user smf and private directories"
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ useradd --system --home-dir %s --shell /usr/sbin/nologin smf (if missing)\n' "${DATA_ROOT}"
    printf '+ install -d -m 0750 -o smf -g smf %s %s %s %s\n' "${DATA_ROOT}" "${CONFIG_DIR}" "${STATE_DIR}" "${LOG_ROOT}"
    printf '+ install -d -m 0755 %s/releases\n' "${INSTALL_ROOT}"
    printf '+ install -d -m 0750 -o root -g root /etc/smf\n'
    return 0
  fi
  if ! id smf >/dev/null 2>&1; then
    useradd --system --home-dir "${DATA_ROOT}" --shell /usr/sbin/nologin smf
  fi
  install -d -m 0755 "${INSTALL_ROOT}/releases"
  install -d -m 0750 -o smf -g smf "${DATA_ROOT}" "${CONFIG_DIR}" "${STATE_DIR}" "${LOG_ROOT}"
  install -d -m 0750 -o root -g root /etc/smf
  touch "${LOG_ROOT}/php-error.log"
  chown smf:smf "${LOG_ROOT}/php-error.log"
  chmod 0640 "${LOG_ROOT}/php-error.log"
}

sync_release() {
  log "Placing release tree at ${RELEASE_DIR}"
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ rsync source -> %s\n' "${RELEASE_DIR}"
    printf '+ ln -sfn %s %s\n' "${RELEASE_DIR}" "${CURRENT_LINK}"
    return 0
  fi
  if [[ -d "${RELEASE_DIR}" && "${FORCE}" -eq 0 ]]; then
    log "Release directory exists; reusing (${RELEASE_DIR}). Use --force to resync."
  else
    mkdir -p "${RELEASE_DIR}"
    # PHP WebUI tree only; never copy live secrets or non-PHP SDK UIs into the release.
    rsync -a --delete \
      --exclude '.git/' \
      --exclude 'sdk/python/' \
      --exclude 'sdk/rust/' \
      --exclude 'Client-Apps/' \
      --exclude 'var/' \
      --exclude '**/__pycache__/' \
      --exclude 'config/providers.json' \
      --exclude 'config/webui-users.json' \
      --exclude 'config/*.env' \
      --exclude 'config/.env*' \
      "${SOURCE}/" "${RELEASE_DIR}/"
  fi
  ln -sfn "${RELEASE_DIR}" "${CURRENT_LINK}"
  # Application code root-owned and world-readable; private data stays under DATA_ROOT.
  chown -R root:root "${RELEASE_DIR}"
  find "${RELEASE_DIR}" -type d -exec chmod 0755 {} +
  find "${RELEASE_DIR}" -type f -exec chmod 0644 {} +
}

resolve_db_dsn() {
  case "${DB_DRIVER}" in
    sqlite) printf 'sqlite:%s/webui.sqlite3' "${STATE_DIR}" ;;
    mysql) printf 'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4' "${DB_HOST}" "${DB_PORT}" "${DB_NAME}" ;;
    pgsql) printf 'pgsql:host=%s;port=%s;dbname=%s' "${DB_HOST}" "${DB_PORT}" "${DB_NAME}" ;;
  esac
}

write_database_json() {
  local dsn="$1"
  local db_json="${CONFIG_DIR}/database.json"
  local tmp
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ write %s (driver=%s)\n' "${db_json}" "${DB_DRIVER}"
    return 0
  fi
  if [[ -f "${db_json}" && "${FORCE}" -eq 0 ]]; then
    log "Keeping existing ${db_json}"
    return 0
  fi
  tmp="$(mktemp)"
  SMF_SETUP_JSON_DSN="${dsn}" SMF_SETUP_JSON_DRIVER="${DB_DRIVER}" \
  SMF_SETUP_JSON_USER="${DB_USER}" SMF_SETUP_JSON_PASSWORD="${DB_PASSWORD}" \
  php -r '
    $payload = [
      "driver" => getenv("SMF_SETUP_JSON_DRIVER") ?: "sqlite",
      "dsn" => getenv("SMF_SETUP_JSON_DSN") ?: "",
      "user" => (getenv("SMF_SETUP_JSON_DRIVER") === "sqlite") ? null : (getenv("SMF_SETUP_JSON_USER") ?: null),
      "password" => (getenv("SMF_SETUP_JSON_DRIVER") === "sqlite") ? "" : (string) getenv("SMF_SETUP_JSON_PASSWORD"),
      "updated_at" => gmdate("c"),
    ];
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
  ' >"${tmp}"
  install -m 0600 -o smf -g smf "${tmp}" "${db_json}"
  rm -f "${tmp}"
  log "Wrote ${db_json}"
}

write_private_config() {
  local dsn
  dsn="$(resolve_db_dsn)"
  log "Private configuration under ${CONFIG_DIR}"
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ copy providers.example.json -> %s (unless exists)\n' "${PROVIDERS_FILE}"
    printf '+ copy webui.env.example -> %s\n' "${ENV_FILE}"
    printf '+ database DSN %s\n' "${dsn}"
    write_database_json "${dsn}"
    return 0
  fi
  umask 077
  if [[ -f "${PROVIDERS_FILE}" && "${FORCE}" -eq 0 ]]; then
    log "Keeping existing ${PROVIDERS_FILE}"
  else
    install -m 0600 -o smf -g smf \
      "${CURRENT_LINK}/config/providers.example.json" "${PROVIDERS_FILE}"
  fi
  if [[ -f "${ENV_FILE}" && "${FORCE}" -eq 0 ]]; then
    log "Keeping existing ${ENV_FILE}"
  else
    install -d -m 0750 -o root -g smf /etc/smf
    install -m 0640 -o root -g smf "${CURRENT_LINK}/config/webui.env.example" "${ENV_FILE}"
    sed -i \
      -e "s|^SMF_PROVIDERS_CONFIG=.*|SMF_PROVIDERS_CONFIG=${PROVIDERS_FILE}|" \
      -e "s|^SMF_WEBUI_USERS_FILE=.*|SMF_WEBUI_USERS_FILE=${USERS_FILE}|" \
      -e "s|^SMF_WEBUI_STATE_DIR=.*|SMF_WEBUI_STATE_DIR=${STATE_DIR}|" \
      -e "s|^SMF_WEBUI_DB_DSN=.*|SMF_WEBUI_DB_DSN=${dsn}|" \
      "${ENV_FILE}"
    if [[ "${DB_DRIVER}" != "sqlite" ]]; then
      if grep -q '^SMF_WEBUI_DB_USER=' "${ENV_FILE}"; then
        sed -i "s|^SMF_WEBUI_DB_USER=.*|SMF_WEBUI_DB_USER=${DB_USER}|" "${ENV_FILE}"
      else
        printf 'SMF_WEBUI_DB_USER=%s\n' "${DB_USER}" >>"${ENV_FILE}"
      fi
      if grep -q '^SMF_WEBUI_DB_PASSWORD=' "${ENV_FILE}"; then
        sed -i "s|^SMF_WEBUI_DB_PASSWORD=.*|SMF_WEBUI_DB_PASSWORD=${DB_PASSWORD}|" "${ENV_FILE}"
      else
        printf 'SMF_WEBUI_DB_PASSWORD=%s\n' "${DB_PASSWORD}" >>"${ENV_FILE}"
      fi
    fi
  fi
  write_database_json "${dsn}"
}

write_server_configs() {
  local tree nginx_src fpm_src
  tree="${CURRENT_LINK}"
  [[ -d "${tree}/deploy/debian13" ]] || tree="${SOURCE}"
  nginx_src="${tree}/deploy/debian13/nginx.conf.example"
  fpm_src="${tree}/deploy/debian13/php-fpm.conf.example"
  [[ -f "${nginx_src}" && -f "${fpm_src}" ]] || die "Missing deploy/debian13 templates in ${tree}"
  log "Writing Nginx/PHP-FPM site configs"
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ render %s from %s\n' "${NGINX_SITE}" "${nginx_src}"
    printf '+ render %s from %s\n' "${FPM_POOL}" "${fpm_src}"
    return 0
  fi
  local tmp
  tmp="$(mktemp)"
  sed -e "s|SMF_HOSTNAME|${HOSTNAME_VALUE}|g" \
      -e "s|SMF_INSTALL_ROOT|${INSTALL_ROOT}|g" \
      "${nginx_src}" >"${tmp}"
  if [[ -f "${NGINX_SITE}" && "${FORCE}" -eq 0 ]]; then
    log "Keeping existing ${NGINX_SITE} (diff available as ${NGINX_SITE}.setup-new)"
    install -m 0644 "${tmp}" "${NGINX_SITE}.setup-new"
  else
    install -m 0644 "${tmp}" "${NGINX_SITE}"
  fi
  local dsn
  dsn="$(resolve_db_dsn)"
  sed \
    -e "s|/var/lib/smf/config/providers.json|${PROVIDERS_FILE}|g" \
    -e "s|/var/lib/smf/config/webui-users.json|${USERS_FILE}|g" \
    -e "s|/var/lib/smf/state|${STATE_DIR}|g" \
    -e "s|/var/log/smf/php-error.log|${LOG_ROOT}/php-error.log|g" \
    -e "s|^env\[SMF_WEBUI_DB_DSN\].*|env[SMF_WEBUI_DB_DSN] = ${dsn}|" \
    "${fpm_src}" >"${tmp}"
  if [[ "${DB_DRIVER}" != "sqlite" ]]; then
    if grep -q '^env\[SMF_WEBUI_DB_USER\]' "${tmp}"; then
      sed -i "s|^env\[SMF_WEBUI_DB_USER\].*|env[SMF_WEBUI_DB_USER] = ${DB_USER}|" "${tmp}"
    else
      printf 'env[SMF_WEBUI_DB_USER] = %s\n' "${DB_USER}" >>"${tmp}"
    fi
    if grep -q '^env\[SMF_WEBUI_DB_PASSWORD\]' "${tmp}"; then
      sed -i "s|^env\[SMF_WEBUI_DB_PASSWORD\].*|env[SMF_WEBUI_DB_PASSWORD] = ${DB_PASSWORD}|" "${tmp}"
    else
      printf 'env[SMF_WEBUI_DB_PASSWORD] = %s\n' "${DB_PASSWORD}" >>"${tmp}"
    fi
  fi
  if [[ -f "${FPM_POOL}" && "${FORCE}" -eq 0 ]]; then
    log "Keeping existing ${FPM_POOL} (wrote ${FPM_POOL}.setup-new)"
    install -d -m 0755 "$(dirname "${FPM_POOL}")"
    install -m 0644 "${tmp}" "${FPM_POOL}.setup-new"
  else
    install -d -m 0755 "$(dirname "${FPM_POOL}")"
    install -m 0644 "${tmp}" "${FPM_POOL}"
  fi
  rm -f "${tmp}"
  if [[ -d /etc/nginx/sites-enabled ]]; then
    ln -sfn "${NGINX_SITE}" /etc/nginx/sites-enabled/smf.conf
    if [[ -L /etc/nginx/sites-enabled/default || -f /etc/nginx/sites-enabled/default ]]; then
      warn "Default Nginx site may still be enabled; disable it if it conflicts."
    fi
  fi
}

create_admin_user() {
  [[ "${CREATE_ADMIN}" -eq 1 ]] || { log "Skipping admin user creation."; return 0; }
  if [[ -f "${USERS_FILE}" && "${FORCE}" -eq 0 ]]; then
    log "Keeping existing ${USERS_FILE} (use --force to recreate/update via create-user.php)"
    return 0
  fi
  log "Creating admin user '${ADMIN_USER}' via create-user.php (password not logged)"
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ SMF_WEBUI_USERS_FILE=%s php webui/setup/create-user.php %s admin <password\n' "${USERS_FILE}" "${ADMIN_USER}"
    return 0
  fi
  local password=""
  if [[ -n "${SMF_SETUP_ADMIN_PASSWORD:-}" ]]; then
    password="${SMF_SETUP_ADMIN_PASSWORD}"
  elif [[ -t 0 ]]; then
    printf 'Admin password for %s: ' "${ADMIN_USER}" >&2
    # shellcheck disable=SC2162
    read -r -s password
    printf '\n' >&2
    printf 'Repeat password: ' >&2
    # shellcheck disable=SC2162
    read -r -s password2
    printf '\n' >&2
    [[ "${password}" == "${password2}" ]] || die "Passwords do not match"
  else
    password="$(cat)"
  fi
  [[ -n "${password}" ]] || die "Empty admin password"
  umask 077
  touch "${USERS_FILE}"
  chown smf:smf "${USERS_FILE}"
  chmod 0600 "${USERS_FILE}"
  if ! printf '%s' "${password}" | env \
      SMF_WEBUI_USERS_FILE="${USERS_FILE}" \
      SMF_WEBUI_PASSWORD_MIN_LENGTH="${SMF_WEBUI_PASSWORD_MIN_LENGTH:-12}" \
      "php${PHP_SERIES}" "${CURRENT_LINK}/webui/setup/create-user.php" "${ADMIN_USER}" admin; then
    unset password
    die "create-user.php failed"
  fi
  unset password
  chown smf:smf "${USERS_FILE}" "${USERS_FILE}.lock" 2>/dev/null || chown smf:smf "${USERS_FILE}"
  chmod 0600 "${USERS_FILE}"
  [[ -f "${USERS_FILE}.lock" ]] && chmod 0600 "${USERS_FILE}.lock"
}

smoke_checks() {
  log "Smoke checks"
  local php_bin="php${PHP_SERIES}"
  command -v "${php_bin}" >/dev/null 2>&1 || php_bin="php"
  if [[ "${DRY_RUN}" -eq 1 ]]; then
    printf '+ %s -l webui/public/index.php and FrontController.php\n' "${php_bin}"
    printf '+ nginx -t / php-fpm%s -t (if not --skip-services)\n' "${PHP_SERIES}"
    return 0
  fi
  "${php_bin}" -l "${CURRENT_LINK}/webui/public/index.php" >/dev/null
  "${php_bin}" -l "${CURRENT_LINK}/webui/src/Core/FrontController.php" >/dev/null
  "${php_bin}" -l "${CURRENT_LINK}/webui/src/Core/WebUiVersion.php" >/dev/null
  if [[ "${SKIP_SERVICES}" -eq 0 && "${DEV_MODE}" -eq 0 ]]; then
    "php-fpm${PHP_SERIES}" -t
    nginx -t
  fi
  if [[ "${SKIP_SERVICES}" -eq 0 && "${DEV_MODE}" -eq 0 ]]; then
    systemctl enable "php${PHP_SERIES}-fpm" nginx
    systemctl restart "php${PHP_SERIES}-fpm"
    systemctl reload nginx || systemctl restart nginx
  fi
  if command -v curl >/dev/null 2>&1 && [[ "${SKIP_SERVICES}" -eq 0 && "${DEV_MODE}" -eq 0 ]]; then
    if curl -fsS -o /dev/null --max-time 5 "http://127.0.0.1/?route=login" 2>/dev/null \
      || curl -fsS -o /dev/null --max-time 5 -H "Host: ${HOSTNAME_VALUE}" "http://127.0.0.1/" 2>/dev/null; then
      log "Local HTTP check: OK"
    else
      warn "Local HTTP check did not succeed yet; verify Nginx server_name and DNS."
    fi
  fi
}

print_next_steps() {
  cat <<EOF

=== Next steps ===
1) Review ${ENV_FILE} and ${FPM_POOL} (SMF_WEBUI_*).
2) Edit ${PROVIDERS_FILE} or use WebUI "Dienst einrichten" / Connections.
3) Keep SMF_WEBUI_READ_ONLY=1 until ready; set to 0 in FPM env for confirmed writes.
4) Prefer HTTPS behind a reverse proxy; then SMF_WEBUI_SECURE_COOKIE=1.
5) Docs: docs/de/php-webui-setup.html · docs/en/php-webui-setup.html
   Provider bind: docs/de/setup-guide.html · ?route=providersetup
EOF
  if [[ "${DEV_MODE}" -eq 1 ]]; then
    cat <<EOF

=== Dev-only (not production) ===
cd ${CURRENT_LINK}
export SMF_PROVIDERS_CONFIG=${PROVIDERS_FILE}
export SMF_WEBUI_USERS_FILE=${USERS_FILE}
export SMF_WEBUI_STATE_DIR=${STATE_DIR}
php${PHP_SERIES} -S 127.0.0.1:8080 -t webui/public
EOF
  fi
}

check_prereqs
install_packages
ensure_user_and_dirs
if [[ "${DRY_RUN}" -eq 0 ]]; then
  require_cmd rsync
fi
sync_release
write_private_config
write_server_configs
create_admin_user
smoke_checks
print_next_steps
log "Setup finished."
