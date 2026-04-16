#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MIGRATIONS_DIR="${ROOT_DIR}/database/migrations"

if [[ -f "${ROOT_DIR}/.env" ]]; then
  while IFS='=' read -r key value; do
    [[ -z "${key}" ]] && continue
    [[ "${key}" =~ ^[[:space:]]*# ]] && continue

    key="$(echo "${key}" | xargs)"
    value="${value:-}"
    value="${value%$'\r'}"

    if [[ "${value}" =~ ^\".*\"$ || "${value}" =~ ^\'.*\'$ ]]; then
      value="${value:1:-1}"
    fi

    export "${key}=${value}"
  done < "${ROOT_DIR}/.env"
fi

: "${PORTAL_DB_HOST:=127.0.0.1}"
: "${PORTAL_DB_PORT:=3306}"
: "${PORTAL_DB_NAME:=client_portal}"
: "${PORTAL_DB_USER:=portal_user}"
: "${PORTAL_DB_PASS:=}"

if [[ -z "${PORTAL_DB_PASS}" ]]; then
  echo "PORTAL_DB_PASS is empty. Set it in .env or environment."
  exit 1
fi

for file in "${MIGRATIONS_DIR}"/*.sql; do
  echo "Applying migration: ${file}"
  mysql \
    --host="${PORTAL_DB_HOST}" \
    --port="${PORTAL_DB_PORT}" \
    --user="${PORTAL_DB_USER}" \
    --password="${PORTAL_DB_PASS}" \
    "${PORTAL_DB_NAME}" < "${file}"
done

echo "Migrations applied successfully."

