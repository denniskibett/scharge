#!/usr/bin/env bash
# On the server, as root. Started by scripts/newyear.sh: run.sh check | test you@mail.com | send
set -uo pipefail
cd "$(dirname "$0")"; DIR=$PWD
PHP=/usr/local/lsws/lsphp83/bin/php; [ -x "$PHP" ] || PHP=$(command -v php)
SHARET=/home/sharet.africa/public_html; SCHARGE=/home/scharge.sharet.africa/laravel
owner() { [ "$1" = "$SHARET" ] && echo share6158 || stat -c %U /home/scharge.sharet.africa; }
art() { local app=$1; shift; (cd "$app" && runuser -u "$(owner "$app")" -- "$PHP" artisan "$@" </dev/null); }
db() { sed -n 's/^DB_DATABASE=//p' "$1/.env" | tr -d "\"'\r"; }
check() {
  for app in "$SHARET" "$SCHARGE"; do
    # "last year" is wrong on 31 December; "this past year" is right on both days
    mysql "$(db "$app")" -e "UPDATE greeting_occasions SET body_1 = REPLACE(body_1, ' last year', ' this past year') WHERE \`key\` = 'newyear'"
    [ "$app" = "$SHARET" ] && echo "--- Sharet" || echo "--- scharge"
    art "$app" emails:greeting newyear
  done
  echo "--- the other platforms"; "$PHP" send.php list
}
case "${1:-}" in
check) check ;;
test)
  for app in "$SHARET" "$SCHARGE"; do art "$app" emails:greeting newyear --test="$2" --set=year=2027; done
  "$PHP" send.php test all "$2" ;;
send)
  exec 9>"$DIR/run.lock"; flock -n 9 || { echo "Already waiting or sending."; exit 1; }
  at=$(date -d 'TZ="Africa/Nairobi" 2026-12-31 10:30' +%s); now=$(date +%s)
  if [ "$now" -lt "$at" ]; then echo "Waiting for 10:30 Nairobi time."; sleep $((at - now)); fi
  for app in "$SHARET" "$SCHARGE"; do
    [ "$app" = "$SHARET" ] && name=Sharet || name=scharge
    n=$(art "$app" emails:greeting newyear | sed -n 's/^\([0-9,]*\) verified people.*/\1/p' | tr -d ,)
    # Most of scharge's 435 are made-up addresses that must stay skipped (25 Dec: 407 bounced)
    if [ -z "$n" ] || [ "$n" -gt 100 ]; then echo "$name: NOT SENT, found '${n:-none}' people and expected 100 or fewer."; continue; fi
    echo "$name: $(art "$app" emails:greeting newyear --send --any-day --set=year=2027 --per-minute=20 | tail -1)"
  done
  "$PHP" send.php send all
  echo "FINISHED $(TZ=Africa/Nairobi date '+%H:%M')" ;;
*) sed -n '2p' "$0"; exit 1 ;;
esac
