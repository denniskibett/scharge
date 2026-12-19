# scharge releases

Every deploy is a version: `VERSION` holds the number, this file says what it changes, and `scripts/push.sh --go`
ships a frozen copy of the commit, adds a line to `/home/scharge.sharet.africa/releases/VERSIONS.log` on the server,
and tags it `v<version>` in git once it is live. To put an older version back:

    bash scripts/push.sh --go --rollback-to v1.0.0

That is a full deploy of that version's code through the same steps (database backup first, listed migrations,
caches). Files that a later version added are not removed (uploads never delete); the database stays as it is.

## v1.0.0 (19 Dec 2026, baseline)
Everything live on 19 Dec 2026: staging commit dc35f7b (staff two-step sign-in, APKs never uploaded by deploys).
Checked read-only: a checksum comparison of that commit against the server's app folder differed only in
`database/data/crm/*.csv` seed files; all code matched.
