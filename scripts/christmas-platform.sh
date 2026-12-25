#!/usr/bin/env bash
# Christmas 2026 email for the platforms without their own send command, one at a time. From the project root:
#   bash scripts/christmas-platform.sh                     how many people each platform has (nothing is sent)
#   bash scripts/christmas-platform.sh breve you@mail.com  a sample to you, then asks for YES before sending to that platform's people
# Platforms: sharet, loans, breve, imaginenation, aiyotickets, aiyoinvites, eserviz. scharge has its own: scripts/christmas.sh
set -euo pipefail
HOST="${DEPLOY_HOST:-root@185.113.249.146}"
DIR=/root/christmas-2026
which="${1:-}"; to="${2:-}"
if [ -n "$which" ]; then
  [[ "$which" =~ ^(sharet|loans|breve|imaginenation|aiyotickets|aiyoinvites|eserviz)$ && "$to" =~ ^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]+$ ]] || { sed -n '2,5p' "$0"; exit 1; }
fi
run() { ssh -o ServerAliveInterval=30 "$HOST" "cd $DIR && PHP=\$(command -v php || echo /usr/local/lsws/lsphp83/bin/php) && \"\$PHP\" send.php $*" </dev/null; }
COPYFILE_DISABLE=1 tar -C "$(dirname "$0")/christmas-platforms" -cf - . | ssh "$HOST" "umask 077; mkdir -p $DIR && tar -C $DIR -xf -"
run list
[ -n "$which" ] || exit 0
echo; run test "$which" "$to"
echo "Look at it in your inbox first. YES sends it to everyone still to go on the '$which' line above."
read -r -p "Type YES to send: " ok
case "$ok" in YES|yes|Yes) run send "$which" ;; *) echo "Nothing sent." ;; esac
