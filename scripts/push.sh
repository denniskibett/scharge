#!/usr/bin/env bash
# Deploy scharge to scharge.sharet.africa from this Mac, safely. Run from the project root:
#
#   bash scripts/push.sh            PREVIEW only (default): build, test, then list what would change on the server
#   bash scripts/push.sh --go       build, test, upload changed files, then run scripts/deploy.sh on the server
#   bash scripts/push.sh --go --skip-tests
#   bash scripts/push.sh --go --rollback-to v1.0.0   put an older version back (a full deploy of that tag: same DB backup, migrations, caches)
#
# Versions (19 Dec 2026): VERSION holds the version being deployed and RELEASES.md must have a "## v<version>" section
# for it. What is uploaded is a FROZEN copy of the commit (a git worktree, built there), never the working folder,
# so edits made while a deploy runs cannot leak in. After a successful --go the commit is tagged v<version> and the
# tag pushed, and a line is added to /home/<site>/releases/VERSIONS.log on the server.
#
# Server layout (docs/SYSTEM_AUDIT.md §13): the app is /home/scharge.sharet.africa/laravel and the web root is
# /home/scharge.sharet.africa/public_html beside it. Uploads never delete anything on the server (live has files the
# repo does not), never touch .env, vendor, storage, uploads or the web root's index.php / .htaccess.
#
# Settings (override per run, e.g. DEPLOY_HOST=root@1.2.3.4 bash scripts/push.sh):
DEPLOY_HOST="${DEPLOY_HOST:-root@185.113.249.146}"
DEPLOY_SITE="${DEPLOY_SITE:-scharge.sharet.africa}"
APP_PATH="${APP_PATH:-/home/${DEPLOY_SITE}/laravel}"
WEB_PATH="${WEB_PATH:-/home/${DEPLOY_SITE}/public_html}"
DEPLOY_PORT="${DEPLOY_PORT:-22}"
# Test suites that pass today (the rest fail until the migrations are rebuilt: SYSTEM_AUDIT.md §2).
TESTS="${TESTS:-RentAutomationTest|CompanyIsolationTest|RentCollectionTest|BookingsTest|WhiteLabelTest|OnboardingTest|CompanyWebsiteTest|MobileAppTest|SignInLocationsTest|KycLogTest}"
set -euo pipefail
cd "$(dirname "$0")/.."

go=0; skip_tests=0; target=""
while [ $# -gt 0 ]; do
  case "$1" in
    --go) go=1 ;;
    --skip-tests) skip_tests=1 ;;
    --rollback-to) target="${2:-}"; [ -n "$target" ] || { echo "--rollback-to needs a tag, e.g. v1.0.0" >&2; exit 1; }; shift ;;
    *) echo "Unknown option: $1 (use --go, --skip-tests, --rollback-to <tag>)" >&2; exit 1 ;;
  esac
  shift
done

# Which commit ships: HEAD (clean tree, VERSION + RELEASES.md section) or an older version's tag
if [ -n "$target" ]; then
  git rev-parse -q --verify "refs/tags/$target" >/dev/null || { echo "No such version tag: '$target'. Known: $(git tag -l 'v[0-9]*' | tr '\n' ' ')" >&2; exit 1; }
  REF="$target"; VERSION="${target#v}"; skip_tests=1
else
  [ -f VERSION ] || { echo "No VERSION file." >&2; exit 1; }
  VERSION=$(tr -d ' \n' < VERSION)
  grep -q "^## v$VERSION" RELEASES.md || { echo "RELEASES.md has no '## v$VERSION' section: say what this version changes." >&2; exit 1; }
  if git rev-parse -q --verify "refs/tags/v$VERSION" >/dev/null && [ "$(git rev-list -n1 "v$VERSION")" != "$(git rev-parse HEAD)" ]; then
    echo "v$VERSION is already a different commit: bump VERSION (and RELEASES.md) first." >&2; exit 1
  fi
  if [ "$go" -eq 1 ] && [ -n "$(git status --porcelain)" ]; then echo "Commit or stash your changes first (a deploy ships the commit, not the folder)." >&2; exit 1; fi
  REF=$(git rev-parse HEAD)
fi

mkdir -p "$HOME/.ssh"
SSH_OPTS=(-p "$DEPLOY_PORT" -o ControlMaster=auto -o "ControlPath=$HOME/.ssh/scharge-%r@%h:%p" -o ControlPersist=120)
ssh_run() { ssh "${SSH_OPTS[@]}" "$DEPLOY_HOST" "$@"; }
finish() { ssh "${SSH_OPTS[@]}" -O exit "$DEPLOY_HOST" 2>/dev/null || true; }

# Frozen copy of that commit: everything below is built and uploaded from it, never from the working folder
SRC=$(mktemp -d "${TMPDIR:-/tmp}/scharge-release.XXXXXX")
git worktree add -q --detach "$SRC" "$REF"
chmod 755 "$SRC"   # mktemp makes it 700; rsync -a would carry that onto the web folder and LiteSpeed answers 403
trap 'git worktree remove --force "$SRC" >/dev/null 2>&1 || true; finish' EXIT
ln -s "$PWD/node_modules" "$SRC/node_modules"
echo "==> v$VERSION, commit $(git rev-parse --short "$REF"): front-end build in the frozen copy"
(cd "$SRC" && npm run build)

if [ "$skip_tests" -eq 0 ]; then
  echo "==> Tests (${TESTS})"
  php -d memory_limit=1G vendor/bin/phpunit --no-progress --filter="${TESTS}"
fi

echo "==> Checking the server"
ssh_run "test -f '${APP_PATH}/artisan'" || { echo "${APP_PATH} is not the scharge app (no artisan). Nothing uploaded." >&2; exit 1; }
ssh_run "test -f '${APP_PATH}/.env'" || { echo "${APP_PATH}/.env is missing. Nothing uploaded." >&2; exit 1; }
web_ok=0
if ssh_run "test -f '${WEB_PATH}/index.php' && grep -q 'laravel' '${WEB_PATH}/index.php'"; then
  web_ok=1
else
  echo "    ${WEB_PATH}/index.php does not load ../laravel: public assets will only go to ${APP_PATH}/public." >&2
fi

mode=(--itemize-changes)
if [ "$go" -eq 0 ]; then
  mode=(--dry-run --itemize-changes)
  echo "==> PREVIEW: files that WOULD change (nothing is uploaded; run with --go to deploy)"
else
  echo "==> Uploading changed files"
fi

# The app (no --delete: the server keeps files the repo does not have).
# --checksum: only files whose content differs travel (timestamps differ on almost everything).
rsync -az --checksum --human-readable "${mode[@]}" -e "ssh ${SSH_OPTS[*]}" \
  --exclude='.env' --exclude='.env.*' --exclude='.git/' --exclude='.DS_Store' --exclude='.phpunit.result.cache' \
  --exclude='node_modules/' --exclude='vendor/' --exclude='tests/' --exclude='.claude/' --exclude='ops/' \
  --exclude='*.sql' --exclude='*.sql.gz' --exclude='database/*.sqlite' \
  --exclude='public/hot' --exclude='public/storage' --exclude='public/uploads/' \
  --exclude='storage/' --exclude='bootstrap/cache/*.php' --exclude='error_log' --exclude='.user.ini' \
  --exclude='public/downloads/*.apk' \
  "$SRC/" "${DEPLOY_HOST}:${APP_PATH}/"

# Public assets to the web root too (built CSS/JS, images), never its index.php or .htaccess, and never the app APKs:
# those are released on their own and live is often newer than this Mac (16 Dec: a deploy would have put back 24 Nov builds).
if [ "$web_ok" -eq 1 ]; then
  rsync -az --checksum --human-readable "${mode[@]}" -e "ssh ${SSH_OPTS[*]}" \
    --exclude='.DS_Store' --exclude='index.php' --exclude='.htaccess' --exclude='hot' --exclude='storage' --exclude='uploads/' --exclude='.well-known/' \
    --exclude='downloads/*.apk' \
    "$SRC/public/" "${DEPLOY_HOST}:${WEB_PATH}/"
fi

if [ "$go" -eq 0 ]; then
  echo "Preview finished. Lines starting with '<f' would be uploaded. Nothing changed on the server."
  echo "Migrations that would run: $(grep -v '^#' scripts/deploy-migrations.txt | grep -c . ) listed in scripts/deploy-migrations.txt"
  exit 0
fi

echo "==> Deploying on the server"
ssh_run "cd '${APP_PATH}' && bash scripts/deploy.sh && owner=\$(stat -c %U '/home/${DEPLOY_SITE}') && chown -R \"\$owner:\$owner\" '${APP_PATH}' && chmod -R ug+rwX storage bootstrap/cache"
ssh_run "chmod 755 '${APP_PATH}' '${WEB_PATH}'"   # never 700/775: LiteSpeed answers 403 (or refuses) otherwise

echo "==> Checking the live site"
for path in /up / /login; do
  code=$(curl -s -o /dev/null -w '%{http_code}' "https://${DEPLOY_SITE}${path}" || echo 000)
  echo "    ${path}  ${code}"
done

# Version log on the server and the git tag: every live version can be put back with --rollback-to
ssh_run "mkdir -p '/home/${DEPLOY_SITE}/releases' && echo '$(date -u +%FT%TZ) v${VERSION} $(git rev-parse --short "$REF") ${target:+rollback}${target:-deploy}' >> '/home/${DEPLOY_SITE}/releases/VERSIONS.log'"
if [ -z "$target" ] && ! git rev-parse -q --verify "refs/tags/v${VERSION}" >/dev/null; then
  git tag -a "v${VERSION}" "$REF" -m "scharge v${VERSION} (deployed $(date -u +%F))" && git push -q origin "v${VERSION}" || echo "  (tag v${VERSION} not pushed: push it by hand)"
fi
echo "Done: v${VERSION} is live at https://${DEPLOY_SITE}"
