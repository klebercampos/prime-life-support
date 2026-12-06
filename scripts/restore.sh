#!/usr/bin/env bash
# Restaura um backup gerado por backup.sh.
# Uso: ./scripts/restore.sh <arquivo-backup.tar.gz>
# Pede confirmação explícita (YES) e cria backup de segurança antes.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=common.sh
source "${SCRIPT_DIR}/common.sh"

if [[ $# -lt 1 ]]; then
  echo "Uso: $0 <arquivo-backup.tar.gz>" >&2
  exit 1
fi

BACKUP_FILE="$1"
if [[ ! -f "${BACKUP_FILE}" ]]; then
  # Try relative to BACKUPS_DIR after roots resolve
  resolve_roots
  if [[ -f "${BACKUPS_DIR}/${BACKUP_FILE}" ]]; then
    BACKUP_FILE="${BACKUPS_DIR}/${BACKUP_FILE}"
  else
    echo "ERRO: arquivo de backup não encontrado: $1" >&2
    exit 1
  fi
else
  BACKUP_FILE="$(cd "$(dirname "${BACKUP_FILE}")" && pwd)/$(basename "${BACKUP_FILE}")"
  resolve_roots
fi

load_env_file

echo "==> Restore Prime Support"
echo "    backup=${BACKUP_FILE}"
echo "    APP_ROOT=${APP_ROOT}"
echo "    DEST uploads: public/uploads + storage/private (e shared/ se existir)"
echo ""
echo "Isto SUBSTITUIRÁ o banco de dados e os arquivos de upload atuais."
confirm_destructive "Digite YES para restaurar este backup"

echo "==> Criando backup de segurança antes do restore..."
"${SCRIPT_DIR}/backup.sh"

WORKDIR="$(mktemp -d "${BACKUPS_DIR}/.restore_XXXXXX")"
cleanup() {
  rm -rf "${WORKDIR}"
}
trap cleanup EXIT

echo "==> Extraindo pacote..."
tar -xzf "${BACKUP_FILE}" -C "${WORKDIR}"

if [[ ! -f "${WORKDIR}/database.sql.gz" ]]; then
  echo "ERRO: database.sql.gz ausente no backup" >&2
  exit 1
fi

DB_DRIVER="${DB_DRIVER:-mysql}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-prime_support}"
DB_USERNAME="${DB_USERNAME:-root}"
DB_PASSWORD="${DB_PASSWORD:-}"

if [[ "${DB_DRIVER}" == "sqlite" ]]; then
  SQLITE_PATH="${DB_SQLITE_PATH:-storage/database.sqlite}"
  if [[ "${SQLITE_PATH}" != /* ]]; then
    SQLITE_PATH="${APP_ROOT}/${SQLITE_PATH}"
  fi
  mkdir -p "$(dirname "${SQLITE_PATH}")"
  echo "==> Restaurando SQLite em ${SQLITE_PATH}..."
  gzip -dc "${WORKDIR}/database.sql.gz" > "${SQLITE_PATH}"
else
  if ! command -v mysql >/dev/null 2>&1; then
    echo "ERRO: cliente mysql não encontrado no PATH" >&2
    exit 1
  fi
  echo "==> Restaurando MySQL (${DB_DATABASE}@${DB_HOST}:${DB_PORT})..."
  export MYSQL_PWD="${DB_PASSWORD}"
  gzip -dc "${WORKDIR}/database.sql.gz" | mysql \
    --host="${DB_HOST}" \
    --port="${DB_PORT}" \
    --user="${DB_USERNAME}" \
    --default-character-set=utf8mb4 \
    "${DB_DATABASE}"
  unset MYSQL_PWD
fi

if [[ -f "${WORKDIR}/uploads.tar.gz" ]]; then
  echo "==> Restaurando uploads..."
  UPLOAD_EXTRACT="${WORKDIR}/uploads_extract"
  mkdir -p "${UPLOAD_EXTRACT}"
  tar -xzf "${WORKDIR}/uploads.tar.gz" -C "${UPLOAD_EXTRACT}"

  restore_tree() {
    local src="$1"
    local dest="$2"
    if [[ -d "${src}" ]]; then
      mkdir -p "${dest}"
      # Copia conteúdo; não apaga arquivos extras fora do backup (mais seguro).
      cp -a "${src}/." "${dest}/"
      echo "    restaurado -> ${dest}"
    fi
  }

  if [[ -d "${SHARED_DIR}/uploads" || -d "${SHARED_DIR}" ]]; then
    restore_tree "${UPLOAD_EXTRACT}/uploads" "${SHARED_DIR}/uploads"
  fi
  if [[ -d "${SHARED_DIR}/private" || -d "${SHARED_DIR}" ]]; then
    restore_tree "${UPLOAD_EXTRACT}/private" "${SHARED_DIR}/private"
  fi
  restore_tree "${UPLOAD_EXTRACT}/storage/private" "${APP_ROOT}/storage/private"
  restore_tree "${UPLOAD_EXTRACT}/public/uploads" "${APP_ROOT}/public/uploads"
else
  echo "AVISO: uploads.tar.gz ausente; pulando restauração de arquivos."
fi

echo "OK: restore concluído a partir de ${BACKUP_FILE}"
echo "Recomendado: verificar GET /health e um chamado com anexo."
