# scharge releases

Every deploy is a version: `VERSION` holds the number, this file says what it changes, and `scripts/push.sh --go`
ships a frozen copy of the commit, adds a line to `/home/scharge.sharet.africa/releases/VERSIONS.log` on the server,
and tags it `v<version>` in git once it is live. To put an older version back:

    bash scripts/push.sh --go --rollback-to v1.0.0

That is a full deploy of that version's code through the same steps (database backup first, listed migrations,
caches). Files that a later version added are not removed (uploads never delete); the database stays as it is.

## v1.2.1 (31 Dec 2026)
- The Greetings page says which year a greeting was sent for. It showed "Not scheduled" after one had gone out. No migrations.

## v1.2.0 (31 Dec 2026)
- Schedule greetings from the dashboard: Greetings > Send on a day shows the email and how many people it reaches, sends you a
  sample, and sets the date and time (Nairobi). `emails:greeting-due` (every minute) sends what is due. Nothing goes out unless
  a person schedules it, each year. It can be moved or cancelled until it starts, and nobody gets the same greeting twice.
- It stops, and says so on the page, when the list has grown well past what staff were shown, or the server was down for
  more than 12 hours at the chosen time.
- A greeting counts for the nearest date's year: New Year sent on 31 December 2026 is `newyear-2027`. The migration renames the
  one sent that day.
- Migration (additive, rollback safe): `greeting_schedules`.
- Company websites: the list of home types per building is sorted in PHP, so its tests run on the test database too. Looks the same.
- The Greetings page no longer counts skipped addresses as people who unsubscribed.

## v1.1.1 (25 Dec 2026)
- Greeting emails show their headline in Unbounded everywhere: drawn as a picture (`App\Support\EmailHeadline`), since Gmail ignores
  web fonts. Names in letters the font lacks stay as text. No migrations.

## v1.1.0 (25 Dec 2026)
- Christmas email to verified, active customer-company users and tenants, each with their own version: `emails:christmas` counts, `--test=<email>`
  sends samples, `--send` sends. From the Mac: `bash scripts/christmas.sh test <email>`, then `send`. Nobody gets it twice.
- Greetings calendar: 28 public holidays, special days and company days with their wording, at Greetings in the sysadmin menu
  (`/admin/greetings`). `emails:greeting` lists and sends them, only on the day unless `--any-day`. Nothing goes out on its own.
- Who was sent each greeting and who viewed it, from a 1x1 picture in the email (approximate).
- Unsubscribe link and mail-app button in greetings (`/unsubscribe/user/{id}`, signed). Account emails still go. Rolling back to
  v1.0.0 breaks these links in emails already sent.
- `push.sh` no longer uploads the frozen copy's `.git` file (it could stop the upload halfway).
- Migrations (additive, rollback safe): `email_opt_outs`, `greeting_sends`, `greeting_occasions`.

## v1.0.0 (19 Dec 2026, baseline)
Everything live on 19 Dec 2026: staging commit dc35f7b (staff two-step sign-in, APKs never uploaded by deploys).
Checked read-only: a checksum comparison of that commit against the server's app folder differed only in
`database/data/crm/*.csv` seed files; all code matched.
