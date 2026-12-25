#!/usr/bin/env bash
# The scharge Christmas email, sent from the live server. Deploy first (scripts/push.sh --go). From the project root:
#   bash scripts/christmas.sh test you@mail.com  send the two samples to you only
#   bash scripts/christmas.sh send               send to everyone, after you type YES
set -euo pipefail
HOST="${DEPLOY_HOST:-root@185.113.249.146}"
SELF="$0"; step="${1:-}"; to="${2:-}"
REMOTE='set -euo pipefail
SITE=/home/scharge.sharet.africa; APP=$SITE/laravel; WEB=$SITE/public_html
cd "$APP"; owner=$(stat -c %U "$SITE")
PHP=$(command -v php || echo /usr/local/lsws/lsphp83/bin/php)
as_site() { runuser -u "$owner" -- "$PHP" artisan "$@"; }
'
case "$step" in
test)
  [[ "$to" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]+$ ]] || { echo "Add your own email address: bash $SELF test you@mail.com"; exit 1; }
  ssh "$HOST" 'bash -s' <<END
$REMOTE
as_site emails:christmas --test=$to </dev/null
END
  ;;
send)
  read -r -p "This emails every verified scharge user. Type YES to send: " ok
  [ "$ok" = YES ] || { echo "Nothing sent."; exit 1; }
  # Runs on the server on its own, so a dropped connection does not stop it
  ssh -o ServerAliveInterval=30 "$HOST" 'bash -s' <<END
$REMOTE
$(cat <<'IN'
log=storage/logs/christmas-2026.log
if pgrep -f "[a]rtisan emails:christmas --send" >/dev/null; then echo "Already sending."; exit 1; fi
touch "$log"; chown "$owner" "$log"
nohup runuser -u "$owner" -- "$PHP" artisan emails:christmas --send --limit=1000 --per-minute=20 >>"$log" 2>&1 </dev/null &
pid=$!
echo "Sending, 20 a minute. You can close this window: it carries on. Progress:"
while kill -0 "$pid" 2>/dev/null; do
  mysql -N -B -e "SELECT CONCAT('  ', COUNT(*), ' sent so far') FROM greeting_sends WHERE greeting='christmas-2026'" "$(sed -n 's/^DB_DATABASE=//p' .env | tr -d '"\r')" || true
  for i in $(seq 1 60); do kill -0 "$pid" 2>/dev/null || break; sleep 1; done
done
tail -n 4 "$log"
IN
)
END
  ;;
*) sed -n '2,4p' "$SELF"; exit 1 ;;
esac
