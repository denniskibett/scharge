#!/usr/bin/env bash
# New Year 2027 email for every platform, sent at 10:30 Nairobi time on 31 December 2026 (at once if it is later). From the project root:
#   bash scripts/newyear.sh you@mail.com   counts, a sample of each to you, then asks before sending
#   bash scripts/newyear.sh progress       how the sending is going
set -euo pipefail
HOST="${DEPLOY_HOST:-root@185.113.249.146}"; DIR=/root/newyear-2027; to="${1:-}"
if [ "$to" = progress ]; then ssh "$HOST" "cat $DIR/run.log"; exit; fi
[[ "$to" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]+$ ]] || { sed -n '2,4p' "$0"; exit 1; }
[ "$(date +%Y%m%d)" -le 20270103 ] || { echo "New Year is over: nothing sent."; exit 1; }
COPYFILE_DISABLE=1 tar -C "$(dirname "$0")/newyear" -cf - . | ssh "$HOST" "umask 077; mkdir -p $DIR && tar -C $DIR -xf - && bash $DIR/run.sh check && bash $DIR/run.sh test $to"
echo; echo "Eight samples are in your inbox. Look at them first."
read -r -p "Type yes to send to everyone at 10:30: " ok
case "$ok" in YES|yes|Yes) ;; *) echo "Nothing sent."; exit 0 ;; esac
ssh "$HOST" "nohup bash $DIR/run.sh send >>$DIR/run.log 2>&1 </dev/null & sleep 3; tail -n 3 $DIR/run.log"
echo "The server does the rest: you can close this window. Later: bash scripts/newyear.sh progress"
