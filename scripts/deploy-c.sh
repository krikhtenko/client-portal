#!/usr/bin/env bash
set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

usage() {
  cat <<'EOF'
Usage:
  ./scripts/deploy-c.sh user@server [options]

Options:
  --branch BRANCH        Git branch to deploy (default: main)
  --app-path PATH        Remote app path (default: /var/www/client-portal/app)
  --php-service NAME     PHP-FPM service name (default: php8.3-fpm)
  --host HOST            Public host for health-check (default: client.colobix.net)
  --skip-migrate         Do not run DB migrations
  --skip-restart         Do not restart PHP-FPM / reload nginx
  --dry-run              Show actions without modifying remote server

Examples:
  ./scripts/deploy-c.sh racktables@client.colobix.net
  ./scripts/deploy-c.sh racktables@client.colobix.net --branch develop --skip-migrate
  ./scripts/deploy-c.sh racktables@client.colobix.net --host client.colobix.net
EOF
}

if [[ $# -lt 1 ]]; then
  usage
  exit 1
fi

REMOTE_SERVER="$1"
shift

BRANCH="main"
REMOTE_APP_PATH="/var/www/client-portal/app"
PHP_SERVICE="php8.3-fpm"
PUBLIC_HOST="client.colobix.net"
RUN_MIGRATIONS="yes"
RESTART_SERVICES="yes"
DRY_RUN="no"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --branch)
      BRANCH="${2:-}"
      shift 2
      ;;
    --app-path)
      REMOTE_APP_PATH="${2:-}"
      shift 2
      ;;
    --php-service)
      PHP_SERVICE="${2:-}"
      shift 2
      ;;
    --host)
      PUBLIC_HOST="${2:-}"
      shift 2
      ;;
    --skip-migrate)
      RUN_MIGRATIONS="no"
      shift
      ;;
    --skip-restart)
      RESTART_SERVICES="no"
      shift
      ;;
    --dry-run)
      DRY_RUN="yes"
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo -e "${RED}Unknown option: $1${NC}"
      usage
      exit 1
      ;;
  esac
done

echo -e "${GREEN}=== Deploy client-portal ===${NC}"
echo "Remote server: ${REMOTE_SERVER}"
echo "Remote path:   ${REMOTE_APP_PATH}"
echo "Branch:        ${BRANCH}"
echo "Public host:   ${PUBLIC_HOST}"
echo "Migrations:    ${RUN_MIGRATIONS}"
echo "Restart:       ${RESTART_SERVICES}"
echo "Dry run:       ${DRY_RUN}"
echo

echo -e "${YELLOW}[1/6] Checking SSH connectivity...${NC}"
if ! ssh -o ConnectTimeout=5 "${REMOTE_SERVER}" "echo connected" >/dev/null 2>&1; then
  echo -e "${RED}SSH connection failed${NC}"
  exit 1
fi
echo -e "${GREEN}✓ SSH connection established${NC}"

echo -e "${YELLOW}[2/6] Validating remote application path...${NC}"
ssh "${REMOTE_SERVER}" "test -d '${REMOTE_APP_PATH}' && test -d '${REMOTE_APP_PATH}/.git'"
echo -e "${GREEN}✓ Remote git checkout found${NC}"

REMOTE_SCRIPT=$(cat <<EOF
set -euo pipefail
cd '${REMOTE_APP_PATH}'

echo 'Current commit:'
git rev-parse --short HEAD

backup_dir='/var/backups/client-portal'
timestamp=\$(date +%Y%m%d_%H%M%S)
release_backup="\${backup_dir}/release_\${timestamp}.tar.gz"

mkdir -p "\${backup_dir}"

if [[ '${DRY_RUN}' == 'yes' ]]; then
  echo '[dry-run] Would create backup:' "\${release_backup}"
  echo '[dry-run] Would fetch branch ${BRANCH}'
  echo '[dry-run] Would fast-forward working tree'
else
  tar -czf "\${release_backup}" \
    --exclude='.git' \
    --exclude='.env' \
    --exclude='var' \
    .
  echo 'Backup created:' "\${release_backup}"

  git fetch origin '${BRANCH}'
  LOCAL_HEAD=\$(git rev-parse HEAD)
  REMOTE_HEAD=\$(git rev-parse "origin/${BRANCH}")

  if [[ "\${LOCAL_HEAD}" == "\${REMOTE_HEAD}" ]]; then
    echo 'Already up to date.'
  else
    git checkout '${BRANCH}'
    git pull --ff-only origin '${BRANCH}'
  fi
fi

echo 'New commit:'
if [[ '${DRY_RUN}' == 'yes' ]]; then
  git rev-parse --short HEAD
else
  git rev-parse --short HEAD
fi

echo 'Running syntax check...'
php -l public/index.php
for file in src/*.php scripts/password_hash.php; do
  if [[ -f "\${file}" ]]; then
    php -l "\${file}"
  fi
done

if [[ '${RUN_MIGRATIONS}' == 'yes' ]]; then
  if [[ '${DRY_RUN}' == 'yes' ]]; then
    echo '[dry-run] Would run migrations'
  else
    bash scripts/migrate.sh
  fi
fi

if [[ '${RESTART_SERVICES}' == 'yes' ]]; then
  if [[ '${DRY_RUN}' == 'yes' ]]; then
    echo '[dry-run] Would restart ${PHP_SERVICE} and reload nginx'
  else
    sudo systemctl restart '${PHP_SERVICE}'
    sudo systemctl reload nginx
  fi
fi

if [[ '${DRY_RUN}' == 'yes' ]]; then
  echo '[dry-run] Would request local health endpoint'
else
  echo 'Health check:'
  curl -kfsS -H 'Host: ${PUBLIC_HOST}' https://127.0.0.1/health
  echo
fi
EOF
)

echo -e "${YELLOW}[3/6] Executing remote deploy steps...${NC}"
ssh -tt "${REMOTE_SERVER}" "${REMOTE_SCRIPT}"
echo -e "${GREEN}✓ Remote deploy steps completed${NC}"

echo -e "${YELLOW}[4/6] Remote git status...${NC}"
ssh "${REMOTE_SERVER}" "cd '${REMOTE_APP_PATH}' && git status --short --branch"
echo -e "${GREEN}✓ Remote tree status displayed${NC}"

echo -e "${YELLOW}[5/6] Public HTTPS check...${NC}"
if [[ "${DRY_RUN}" == "yes" ]]; then
  echo "[dry-run] Skipping public HTTPS check"
else
  ssh "${REMOTE_SERVER}" "curl -kfsS -H 'Host: ${PUBLIC_HOST}' -o /dev/null -w '%{http_code}\n' https://127.0.0.1/" || true
fi

echo -e "${YELLOW}[6/6] Done.${NC}"
echo -e "${GREEN}client-portal deployment finished${NC}"
