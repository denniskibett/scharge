#!/usr/bin/env bash
# scharge addresses that do not exist, from the server's mail log. From the project root:
#   bash scripts/email-bounces.sh        count them, by company and by the day the account was added (nothing changes)
#   bash scripts/email-bounces.sh --go   also leave them out of future greeting emails (email_opt_outs, via "bounced"), and every
#                                        Danaff tenant (via "generated"): their addresses were made up, so one that works may be a stranger's.
# Accounts, tenancies and bills are never changed. To undo: DELETE FROM email_opt_outs WHERE via IN ('bounced', 'generated');
# Only "no such mailbox" and "no such domain" count: not a full inbox, not blocked mail, and not an address that also accepted an email.
set -euo pipefail
HOST="${DEPLOY_HOST:-root@185.113.249.146}"
go="${1:-}"; [[ -z "$go" || "$go" = --go ]] || { sed -n '2,7p' "$0"; exit 1; }
{ echo "GO='$go'"; cat <<'REMOTE'; } | ssh "$HOST" 'bash -s'
set -euo pipefail
umask 077; t=$(mktemp -d); trap 'rm -rf "$t"' EXIT
db=$(sed -n 's/^DB_DATABASE=//p' /home/scharge.sharet.africa/laravel/.env | tr -d "\"'\r")
for f in ${MAIL_LOGS:-/var/log/maillog* /var/log/mail.log*}; do
  [ -f "$f" ] || continue
  case "$f" in *.gz) zcat "$f" ;; *) cat "$f" ;; esac
done | grep 'postfix/smtp\[' | sed -nE 's/.* to=<([^>]+)>,.* dsn=([0-9.]+), status=(sent|bounced).*/\3 \2 \1/p' > "$t/all" || true
clean() { tr 'A-Z' 'a-z' | { grep -E '^[a-z0-9._%+-]+@[a-z0-9.-]+$' || true; } | sort -u; }
awk '$1=="sent"{print $3}' "$t/all" | clean > "$t/ok"
awk '$1=="bounced" && ($2=="5.1.1" || $2=="5.1.2" || $2=="5.4.4"){print $3}' "$t/all" | clean | comm -23 - "$t/ok" > "$t/bad"
echo "$(wc -l < "$t/bad" | tr -d ' ') addresses in the mail log do not exist."
[ -s "$t/bad" ] || exit 0
{
  echo "CREATE TEMPORARY TABLE bad (email VARCHAR(191) PRIMARY KEY) DEFAULT CHARSET=utf8mb4;"
  sed "s/.*/INSERT IGNORE INTO bad VALUES ('&');/" "$t/bad"
  cat <<'SQL'
CREATE TEMPORARY TABLE who AS SELECT u.id, LOWER(TRIM(u.email)) AS email, DATE(u.created_at) AS added_on, t.id IS NOT NULL AS tenant, EXISTS(SELECT 1 FROM tenancies y JOIN tenants yt ON yt.id = y.tenant_id WHERE yt.user_id = u.id) AS has_home,
    COALESCE(u.company_id, t.company_id, (SELECT COALESCE(y.company_id, n.company_id, p.company_id) FROM tenancies y JOIN tenants yt ON yt.id = y.tenant_id LEFT JOIN units n ON n.id = y.unit_id LEFT JOIN properties p ON p.id = n.property_id WHERE yt.user_id = u.id ORDER BY y.id DESC LIMIT 1)) AS company_id
  FROM users u LEFT JOIN (SELECT user_id, MAX(id) AS id, MAX(company_id) AS company_id FROM tenants GROUP BY user_id) t ON t.user_id = u.id
  WHERE u.email LIKE '%_@_%' AND u.email NOT LIKE '%@tenant.com';
ALTER TABLE who ADD COLUMN company VARCHAR(255) DEFAULT '(no company)', ADD COLUMN bounced TINYINT DEFAULT 0;
UPDATE who w JOIN companies c ON c.id = w.company_id SET w.company = c.name;
UPDATE who w JOIN bad b ON CONVERT(w.email USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(b.email USING utf8mb4) COLLATE utf8mb4_unicode_ci SET w.bounced = 1;
SELECT company, COUNT(*) AS accounts, SUM(tenant) AS tenants, SUM(has_home) AS with_a_tenancy, SUM(bounced) AS address_does_not_exist FROM who GROUP BY company ORDER BY 5 DESC, 2 DESC LIMIT 12;
SELECT added_on, COUNT(*) AS address_does_not_exist FROM who WHERE bounced = 1 GROUP BY added_on ORDER BY 2 DESC LIMIT 6;
SELECT COUNT(*) AS would_be_left_out FROM who WHERE bounced = 1 OR (tenant = 1 AND company LIKE 'Danaff%');
SQL
  [ "$GO" != --go ] || cat <<'SQL'
INSERT IGNORE INTO email_opt_outs (email, user_id, via, created_at) SELECT email, id, IF(bounced = 1, 'bounced', 'generated'), UTC_TIMESTAMP() FROM who WHERE bounced = 1 OR (tenant = 1 AND company LIKE 'Danaff%');
SELECT via, COUNT(*) AS left_out_of_greetings FROM email_opt_outs GROUP BY via;
SQL
} > "$t/run.sql"
mysql -t "$db" < "$t/run.sql"
REMOTE
