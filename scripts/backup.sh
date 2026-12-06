#!/usr/bin/env bash
# Cria backup comprimido do MySQL + tar dos uploads.
# Uso: ./scripts/backup.sh
# Credenciais: lidas do .env (DB_*). Nenhuma senha fica no script.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=common.sh
source "${SCRIPT_DIR}/common.sh"

resolve_roots
load_env_file

VERSION="$(read_app_version)"
STAMP="$(date +%Y%m%d-%H%M%S)"
SAFE_VERSION="$(echo "${VERSION}" | tr '/ ' '__')"
BASENAME="prime-support_${SAFE_VERSION}_${STAMP}"

mkdir -p "${BACKUPS_DIR}"
WORKDIR="$(mktemp -d "${BACKUPS_DIR}/.tmp_${STAMP}_XXXXXX")"
cleanup() {
  rm -rf "${WORKDIR}"
}
trap cleanup EXIT

echo "==> Backup Prime Support"
echo "    APP_ROOT=${APP_ROOT}"
echo "    BACKUPS_DIR=${BACKUPS_DIR}"
echo "    versão=${VERSION}"
echo "    stamp=${STAMP}"

DB_DRIVER="${DB_DRIVER:-mysql}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-prime_support}"
DB_USERNAME="${DB_USERNAME:-root}"
DB_PASSWORD="${DB_PASSWORD:-}"

DUMP_FILE="${WORKDIR}/database.sql.gz"
UPLOADS_TAR="${WORKDIR}/uploads.tar.gz"
META_FILE="${WORKDIR}/backup-meta.txt"

{
  echo "created_at=$(date -Iseconds)"
  echo "version=${VERSION}"
  echo "db_driver=${DB_DRIVER}"
  echo "db_database=${DB_DATABASE}"
  echo "app_root=${APP_ROOT}"
} > "${META_FILE}"

if [[ "${DB_DRIVER}" == "sqlite" ]]; then
  SQLITE_PATH="${DB_SQLITE_PATH:-storage/database.sqlite}"
  if [[ "${SQLITE_PATH}" != /* ]]; then
    SQLITE_PATH="${APP_ROOT}/${SQLITE_PATH}"
  fi
  if [[ ! -f "${SQLITE_PATH}" ]]; then
    echo "ERRO: SQLite não encontrado: ${SQLITE_PATH}" >&2
    exit 1
  fi
  echo "==> Copiando SQLite..."
  gzip -c "${SQLITE_PATH}" > "${DUMP_FILE}"
else
  if ! command -v mysqldump >/dev/null 2>&1; then
    echo "ERRO: mysqldump não encontrado no PATH" >&2
    exit 1
  fi
  echo "==> Dump MySQL (${DB_DATABASE}@${DB_HOST}:${DB_PORT})..."
  export MYSQL_PWD="${DB_PASSWORD}"
  mysqldump \
    --host="${DB_HOST}" \
    --port="${DB_PORT}" \
    --user="${DB_USERNAME}" \
    --single-transaction \
    --routines \
    --triggers \
    --events \
    --default-character-set=utf8mb4 \
    "${DB_DATABASE}" | gzip -c > "${DUMP_FILE}"
  unset MYSQL_PWD
fi

echo "==> Empacotando uploads / anexos..."
TAR_ARGS=()
# Prefer shared uploads when present; always include release paths that exist.
if [[ -d "${SHARED_DIR}/uploads" ]]; then
  TAR_ARGS+=(-C "${SHARED_DIR}" uploads)
fi
if [[ -d "${SHARED_DIR}/private" ]]; then
  TAR_ARGS+=(-C "${SHARED_DIR}" private)
fi
if [[ -d "${APP_ROOT}/storage/private" ]]; then
  TAR_ARGS+=(-C "${APP_ROOT}" storage/private)
fi
if [[ -d "${APP_ROOT}/public/uploads" ]]; then
  TAR_ARGS+=(-C "${APP_ROOT}" public/uploads)
fi

if [[ ${#TAR_ARGS[@]} -eq 0 ]]; then
  echo "AVISO: nenhum diretório de uploads encontrado; criando tar vazio."
  tar -czf "${UPLOADS_TAR}" -T /dev/null
else
  tar -czf "${UPLOADS_TAR}" "${TAR_ARGS[@]}"
fi

ARCHIVE="${BACKUPS_DIR}/${BASENAME}.tar.gz"
echo "==> Montando arquivo final: ${ARCHIVE}"
tar -czf "${ARCHIVE}" -C "${WORKDIR}" database.sql.gz uploads.tar.gz backup-meta.txt

KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"
echo "==> Removendo backups com mais de ${KEEP_DAYS} dias em ${BACKUPS_DIR}..."
find "${BACKUPS_DIR}" -maxdepth 1 -type f -name 'prime-support_*.tar.gz' -mtime "+${KEEP_DAYS}" -print -delete || true

BYTES="$(wc -c < "${ARCHIVE}" | tr -d ' ')"
echo "OK: backup criado (${BYTES} bytes): ${ARCHIVE}"
