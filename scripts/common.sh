#!/usr/bin/env bash
# Shared helpers for backup / restore / deploy / rollback.
# shellcheck disable=SC2034

set -euo pipefail

scripts_dir() {
  cd "$(dirname "${BASH_SOURCE[1]}")" && pwd
}

# Resolve application / deploy roots.
# Prefer DEPLOY_ROOT when set (parent of releases/, current, shared/).
# Otherwise: if script lives under .../current/scripts or .../releases/<tag>/scripts,
# treat parent-of-parent as DEPLOY_ROOT when siblings current|releases|shared exist.
resolve_roots() {
  local script_dir
  script_dir="$(cd "$(dirname "${BASH_SOURCE[1]}")" && pwd)"
  APP_ROOT="$(cd "${script_dir}/.." && pwd)"

  if [[ -n "${DEPLOY_ROOT:-}" ]]; then
    DEPLOY_ROOT="$(cd "${DEPLOY_ROOT}" && pwd)"
  else
    local parent
    parent="$(cd "${APP_ROOT}/.." && pwd)"
    if [[ -d "${parent}/shared" && ( -d "${parent}/releases" || -L "${parent}/current" || -d "${parent}/current" ) ]]; then
      DEPLOY_ROOT="${parent}"
      APP_ROOT="$(cd "${DEPLOY_ROOT}/current" 2>/dev/null && pwd || echo "${APP_ROOT}")"
    else
      DEPLOY_ROOT="${APP_ROOT}"
    fi
  fi

  SHARED_DIR="${DEPLOY_ROOT}/shared"
  RELEASES_DIR="${DEPLOY_ROOT}/releases"
  CURRENT_LINK="${DEPLOY_ROOT}/current"

  if [[ -d "${SHARED_DIR}/backups" ]]; then
    BACKUPS_DIR="${SHARED_DIR}/backups"
  elif [[ -d "${APP_ROOT}/storage/backups" ]]; then
    BACKUPS_DIR="${APP_ROOT}/storage/backups"
  elif [[ -d "${SHARED_DIR}" ]]; then
    BACKUPS_DIR="${SHARED_DIR}/backups"
  else
    BACKUPS_DIR="${APP_ROOT}/storage/backups"
  fi
}

load_env_file() {
  local env_file="${1:-}"
  if [[ -z "${env_file}" ]]; then
    if [[ -f "${SHARED_DIR}/.env" ]]; then
      env_file="${SHARED_DIR}/.env"
    elif [[ -f "${APP_ROOT}/.env" ]]; then
      env_file="${APP_ROOT}/.env"
    else
      echo "ERRO: arquivo .env não encontrado em ${SHARED_DIR}/.env nem ${APP_ROOT}/.env" >&2
      return 1
    fi
  fi

  if [[ ! -f "${env_file}" ]]; then
    echo "ERRO: .env não encontrado: ${env_file}" >&2
    return 1
  fi

  # Export KEY=VALUE (sem imprimir segredos). Aspas simples/duplas externas são removidas.
  local line key value
  while IFS= read -r line || [[ -n "${line}" ]]; do
    line="${line%$'\r'}"
    [[ -z "${line}" || "${line}" =~ ^[[:space:]]*# ]] && continue
    [[ "${line}" =~ ^[A-Za-z_][A-Za-z0-9_]*= ]] || continue
    key="${line%%=*}"
    value="${line#*=}"
    if [[ "${value}" =~ ^\"(.*)\"$ ]]; then
      value="${BASH_REMATCH[1]}"
    elif [[ "${value}" =~ ^\'(.*)\'$ ]]; then
      value="${BASH_REMATCH[1]}"
    fi
    export "${key}=${value}"
  done < "${env_file}"
  ENV_FILE="${env_file}"
}

read_app_version() {
  local version_file="${1:-${APP_ROOT}/VERSION}"
  if [[ -f "${version_file}" ]]; then
    tr -d '\r\n' < "${version_file}"
  else
    echo "unknown"
  fi
}

confirm_destructive() {
  local prompt="${1:-Confirma? digite YES para continuar}"
  local answer
  echo ""
  echo "ATENÇÃO: ação destrutiva."
  read -r -p "${prompt}: " answer
  if [[ "${answer}" != "YES" ]]; then
    echo "Abortado (confirmação diferente de YES)."
    exit 1
  fi
}

uploads_paths() {
  # Space-separated relative paths (from APP_ROOT) that may contain uploads.
  local paths=()
  if [[ -d "${APP_ROOT}/storage/private" ]]; then
    paths+=("storage/private")
  fi
  if [[ -d "${APP_ROOT}/public/uploads" ]]; then
    paths+=("public/uploads")
  fi
  if [[ -d "${SHARED_DIR}/uploads" && "${SHARED_DIR}" != "${APP_ROOT}" ]]; then
    # When packaging from shared, use absolute via -C later
    :
  fi
  printf '%s\n' "${paths[@]}"
}

php_fpm_reload() {
  if [[ -n "${PHP_FPM_SERVICE:-}" ]]; then
    echo "Recarregando PHP-FPM (${PHP_FPM_SERVICE})..."
    if command -v systemctl >/dev/null 2>&1; then
      sudo systemctl reload "${PHP_FPM_SERVICE}"
      return 0
    fi
  fi

  for svc in php8.3-fpm php8.2-fpm php8.1-fpm php-fpm; do
    if command -v systemctl >/dev/null 2>&1 && systemctl list-unit-files "${svc}.service" >/dev/null 2>&1; then
      if systemctl is-active --quiet "${svc}"; then
        echo "Recarregando PHP-FPM (${svc})..."
        sudo systemctl reload "${svc}"
        return 0
      fi
    fi
  done

  echo "AVISO: serviço php-fpm não encontrado para reload. Reinicie o PHP-FPM manualmente se necessário."
}

check_health_json() {
  local json="${1:-}"
  if [[ -z "${json}" ]]; then
    return 1
  fi
  echo "${json}" | grep -q '"db"[[:space:]]*:[[:space:]]*"ok"'
}

run_health_check() {
  # Args: release_dir [health_url]
  local release_dir="${1:-${APP_ROOT}}"
  local health_url="${2:-${HEALTH_URL:-}}"
  local output=""

  if [[ -n "${health_url}" ]]; then
    echo "Checando health via HTTP: ${health_url}"
    if ! command -v curl >/dev/null 2>&1; then
      echo "ERRO: curl não encontrado" >&2
      return 1
    fi
    output="$(curl -fsS --max-time 15 "${health_url}" || true)"
  elif command -v php >/dev/null 2>&1 && [[ -f "${release_dir}/public/health.php" ]]; then
    echo "Checando health via PHP CLI: ${release_dir}/public/health.php"
    output="$(cd "${release_dir}" && php public/health.php 2>/dev/null || true)"
  else
    echo "ERRO: não foi possível executar health check (defina HEALTH_URL ou instale php + health.php)" >&2
    return 1
  fi

  echo "Resposta health: ${output}"
  if check_health_json "${output}"; then
    return 0
  fi
  return 1
}
