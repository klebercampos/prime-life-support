#!/usr/bin/env bash
# Rollback rápido: aponta current para a release anterior (ou a tag indicada).
# NÃO altera o banco de dados.
# Uso:
#   ./scripts/rollback.sh          # volta para a release imediatamente anterior
#   ./scripts/rollback.sh <tag>    # aponta para releases/<tag>

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=common.sh
source "${SCRIPT_DIR}/common.sh"

resolve_roots

if [[ ! -d "${RELEASES_DIR}" ]]; then
  echo "ERRO: ${RELEASES_DIR} não existe. Rollback só funciona no layout releases/current/shared." >&2
  exit 1
fi

TARGET_TAG="${1:-}"
CURRENT_TARGET=""
if [[ -L "${CURRENT_LINK}" || -d "${CURRENT_LINK}" ]]; then
  CURRENT_TARGET="$(readlink -f "${CURRENT_LINK}" 2>/dev/null || true)"
fi

echo "==> Rollback Prime Support"
echo "    DEPLOY_ROOT=${DEPLOY_ROOT}"
echo "    current atual=${CURRENT_TARGET:-nenhum}"

if [[ -n "${TARGET_TAG}" ]]; then
  TARGET_DIR="${RELEASES_DIR}/${TARGET_TAG}"
  if [[ ! -d "${TARGET_DIR}" ]]; then
    echo "ERRO: release não encontrada: ${TARGET_DIR}" >&2
    echo "Releases disponíveis:" >&2
    ls -1 "${RELEASES_DIR}" >&2 || true
    exit 1
  fi
else
  mapfile -t ALL_RELEASES < <(find "${RELEASES_DIR}" -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\n' 2>/dev/null | sort -nr | awk '{print $2}')
  if [[ ${#ALL_RELEASES[@]} -eq 0 ]]; then
    echo "ERRO: nenhuma release em ${RELEASES_DIR}" >&2
    exit 1
  fi

  TARGET_DIR=""
  for dir in "${ALL_RELEASES[@]}"; do
    resolved="$(readlink -f "${dir}" 2>/dev/null || true)"
    if [[ -n "${CURRENT_TARGET}" && "${resolved}" == "${CURRENT_TARGET}" ]]; then
      continue
    fi
    TARGET_DIR="${dir}"
    break
  done

  # Se current não está na lista (ou só há uma), pegue a segunda mais recente ou a primeira diferente
  if [[ -z "${TARGET_DIR}" ]]; then
    if [[ ${#ALL_RELEASES[@]} -ge 2 ]]; then
      TARGET_DIR="${ALL_RELEASES[1]}"
    else
      echo "ERRO: não há release anterior distinta da atual." >&2
      exit 1
    fi
  fi
fi

if [[ -n "${CURRENT_TARGET}" && "$(readlink -f "${TARGET_DIR}")" == "${CURRENT_TARGET}" ]]; then
  echo "Nada a fazer: current já aponta para ${TARGET_DIR}"
  exit 0
fi

echo "    destino=${TARGET_DIR}"
echo "AVISO: o banco NÃO será revertido. Apenas o código (symlink current)."
confirm_destructive "Digite YES para apontar current para esta release"

START_TS="$(date +%s%3N 2>/dev/null || date +%s)"

TMP_LINK="${DEPLOY_ROOT}/.current.rollback.$$"
ln -sfn "${TARGET_DIR}" "${TMP_LINK}"
mv -Tf "${TMP_LINK}" "${CURRENT_LINK}"

php_fpm_reload

END_TS="$(date +%s%3N 2>/dev/null || date +%s)"
echo "OK: rollback concluído."
echo "    current -> $(readlink -f "${CURRENT_LINK}")"
if [[ "${START_TS}" =~ ^[0-9]+$ && "${END_TS}" =~ ^[0-9]+$ ]]; then
  echo "    tempo aproximado: $((END_TS - START_TS)) ms (meta < 5000 ms para a troca de symlink + reload)"
fi
