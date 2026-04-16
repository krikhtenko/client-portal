#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MIGRATIONS_DIR="${ROOT_DIR}/database/migrations"

if [[ -f "${ROOT_DIR}/.env" ]]; then
  # shellcheck disable=SC1091
  source "${ROOT_DIR}/.env"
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

