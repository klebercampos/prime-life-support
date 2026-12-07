#!/usr/bin/env bash
# Deploy baseado em tags com releases/ + current + shared/.
# Uso: ./scripts/deploy.sh <tag>
# Em falha (tag inválida, migrate, /health), NÃO troca o symlink current.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=common.sh
source "${SCRIPT_DIR}/common.sh"

if [[ $# -lt 1 ]]; then
  echo "Uso: $0 <tag>" >&2
  echo "Exemplo: $0 v1.0.0-baseline" >&2
  exit 1
fi

TAG="$1"
# Normalize release directory name (strip leading v is optional; keep tag as-is)
RELEASE_NAME="${TAG}"

resolve_roots

if [[ ! -d "${SHARED_DIR}" ]]; then
  echo "ERRO: layout de deploy incompleto. Esperado: ${SHARED_DIR}" >&2
  echo "Veja docs/DEPLOY.md para migrar do layout git-pull para releases/current/shared." >&2
  exit 1
fi

mkdir -p "${RELEASES_DIR}" "${BACKUPS_DIR}"

RELEASE_DIR="${RELEASES_DIR}/${RELEASE_NAME}"
PREVIOUS_CURRENT=""
if [[ -L "${CURRENT_LINK}" ]]; then
  PREVIOUS_CURRENT="$(readlink -f "${CURRENT_LINK}" || true)"
elif [[ -d "${CURRENT_LINK}" ]]; then
  PREVIOUS_CURRENT="$(cd "${CURRENT_LINK}" && pwd)"
fi

echo "==> Deploy Prime Support"
echo "    DEPLOY_ROOT=${DEPLOY_ROOT}"
echo "    tag=${TAG}"
echo "    release=${RELEASE_DIR}"
echo "    current anterior=${PREVIOUS_CURRENT:-nenhum}"

fail_keep_current() {
  local reason="$1"
  echo ""
  echo "FALHA NO DEPLOY: ${reason}"
  echo "O symlink current NÃO foi alterado${PREVIOUS_CURRENT:+ (ainda aponta para ${PREVIOUS_CURRENT})}."
  echo "Como proceder:"
  echo "  1. Corrija a causa (tag, .env, banco, permissões, HEALTH_URL)."
  echo "  2. Remova a release incompleta se quiser: rm -rf '${RELEASE_DIR}'"
  echo "  3. Rode novamente: $0 ${TAG}"
  echo "  4. Se o site estiver instável por outro motivo: ./scripts/rollback.sh"
  exit 1
}

# --- 1) Backup de segurança ---
echo "==> 1/7 Backup pré-deploy..."
if [[ -x "${SCRIPT_DIR}/backup.sh" ]]; then
  "${SCRIPT_DIR}/backup.sh" || fail_keep_current "backup.sh falhou"
elif [[ -x "${PREVIOUS_CURRENT}/scripts/backup.sh" ]]; then
  "${PREVIOUS_CURRENT}/scripts/backup.sh" || fail_keep_current "backup.sh falhou"
else
  echo "AVISO: backup.sh não encontrado; continuando sem backup automático."
fi

# --- 2) Obter código da tag ---
echo "==> 2/7 Baixando tag ${TAG} para ${RELEASE_DIR}..."
if [[ -e "${RELEASE_DIR}" ]]; then
  echo "ERRO: release já existe: ${RELEASE_DIR}" >&2
  echo "Remova-a manualmente ou use outra tag. current não foi alterado." >&2
  exit 1
fi

mkdir -p "${RELEASE_DIR}"

GIT_SOURCE="${GIT_SOURCE:-${DEPLOY_ROOT}/repo}"
if [[ ! -d "${GIT_SOURCE}/.git" && ! -f "${GIT_SOURCE}/HEAD" ]]; then
  # Fallback: repositório atual (layout legado ou checkout auxiliar)
  if [[ -d "${APP_ROOT}/.git" ]]; then
    GIT_SOURCE="${APP_ROOT}"
  elif [[ -d "${DEPLOY_ROOT}/.git" ]]; then
    GIT_SOURCE="${DEPLOY_ROOT}"
  else
    rm -rf "${RELEASE_DIR}"
    fail_keep_current "nenhum repositório git em GIT_SOURCE=${GIT_SOURCE:-?} (defina GIT_SOURCE ou clone em ${DEPLOY_ROOT}/repo)"
  fi
fi

if ! command -v git >/dev/null 2>&1; then
  rm -rf "${RELEASE_DIR}"
  fail_keep_current "git não encontrado"
fi

(
  cd "${GIT_SOURCE}"
  git fetch --tags --force "${GIT_REMOTE:-origin}" "${TAG}" 2>/dev/null || git fetch --tags --force "${GIT_REMOTE:-origin}" || true
  if ! git rev-parse -q --verify "refs/tags/${TAG}" >/dev/null; then
    exit 2
  fi
  git archive --format=tar "refs/tags/${TAG}"
) | tar -x -C "${RELEASE_DIR}" || {
  status=$?
  rm -rf "${RELEASE_DIR}"
  if [[ ${status} -eq 2 ]]; then
    fail_keep_current "tag inválida ou inexistente: ${TAG}"
  fi
  fail_keep_current "falha ao extrair tag ${TAG} (git archive)"
}

if [[ ! -f "${RELEASE_DIR}/public/index.php" ]]; then
  rm -rf "${RELEASE_DIR}"
  fail_keep_current "release inválida (public/index.php ausente)"
fi

# --- 3) Ligar shared ---
echo "==> 3/7 Ligando shared (.env, uploads, logs, private)..."
link_shared() {
  local target="$1"
  local link_path="$2"
  mkdir -p "$(dirname "${link_path}")"
  rm -rf "${link_path}"
  ln -sfn "${target}" "${link_path}"
}

mkdir -p \
  "${SHARED_DIR}/uploads" \
  "${SHARED_DIR}/private" \
  "${SHARED_DIR}/logs" \
  "${SHARED_DIR}/backups" \
  "${SHARED_DIR}/storage"

if [[ ! -f "${SHARED_DIR}/.env" ]]; then
  rm -rf "${RELEASE_DIR}"
  fail_keep_current "shared/.env ausente — copie o .env de produção para ${SHARED_DIR}/.env"
fi

link_shared "${SHARED_DIR}/.env" "${RELEASE_DIR}/.env"
link_shared "${SHARED_DIR}/uploads" "${RELEASE_DIR}/public/uploads"
mkdir -p "${RELEASE_DIR}/storage"
link_shared "${SHARED_DIR}/private" "${RELEASE_DIR}/storage/private"
link_shared "${SHARED_DIR}/logs" "${RELEASE_DIR}/storage/logs"

# --- 4) Migrate (opcional) ---
echo "==> 4/7 Migrações..."
run_migrate() {
  local dir="$1"
  if [[ -f "${dir}/scripts/migrate.php" ]]; then
    (cd "${dir}" && php scripts/migrate.php up)
  elif [[ -f "${dir}/bin/migrate" ]]; then
    (cd "${dir}" && php bin/migrate)
  elif [[ -x "${dir}/scripts/migrate.sh" ]]; then
    (cd "${dir}" && ./scripts/migrate.sh)
  else
    echo "    Nenhuma migrate unificada encontrada (scripts/migrate.php). Pulando."
    echo "    Migrations pontuais em migrations/ devem ser aplicadas conscientemente se necessário."
    return 0
  fi
}

if ! run_migrate "${RELEASE_DIR}"; then
  fail_keep_current "migrate falhou na release ${RELEASE_NAME}"
fi

# --- 5) Health check da NOVA release (antes de trocar current) ---
echo "==> 5/7 Health check da nova release..."
# CLI verifica a release ainda não publicada; HEALTH_URL opcional sobrescreve (use só se apontar para a nova).
if ! run_health_check "${RELEASE_DIR}" "${HEALTH_URL:-}"; then
  fail_keep_current "/health falhou ou db!=ok na release ${RELEASE_NAME}"
fi

# --- 6) Trocar symlink atomicamente ---
echo "==> 6/7 Atualizando symlink current -> ${RELEASE_DIR}..."
TMP_LINK="${DEPLOY_ROOT}/.current.new.$$"
ln -sfn "${RELEASE_DIR}" "${TMP_LINK}"
mv -Tf "${TMP_LINK}" "${CURRENT_LINK}"

# --- 7) Reload + retenção ---
echo "==> 7/7 Reload PHP-FPM e retenção de releases..."
php_fpm_reload

KEEP_RELEASES="${KEEP_RELEASES:-5}"
mapfile -t ALL_RELEASES < <(find "${RELEASES_DIR}" -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\n' 2>/dev/null | sort -nr | awk '{print $2}')
if [[ ${#ALL_RELEASES[@]} -gt ${KEEP_RELEASES} ]]; then
  for old in "${ALL_RELEASES[@]:${KEEP_RELEASES}}"; do
    # Nunca apagar a release atualmente linkada
    if [[ "$(readlink -f "${CURRENT_LINK}" 2>/dev/null || true)" == "$(readlink -f "${old}" 2>/dev/null || true)" ]]; then
      continue
    fi
    echo "    removendo release antiga: ${old}"
    rm -rf "${old}"
  done
fi

echo ""
echo "OK: deploy ${TAG} concluído."
echo "    current -> $(readlink -f "${CURRENT_LINK}")"
echo "Verifique: curl -fsS https://SEU_HOST/health"
