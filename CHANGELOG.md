# Changelog

Every build that leaves this Mac has a section here and a tag `mobile-v<version>`. Builds before 1.1.1+3 were made
before the app was in git and are not recorded.

## 1.4.2+8 (22 Dec 2026)

- Notifications switched on: the app now carries the scharge Firebase file, so bills, reminders, bill links and
  receipts arrive as phone notifications (tap one to open the bill). The server's Firebase key is saved on
  Integrations › scharge app. Without notifications allowed, the server still falls back to SMS.

## 1.4.1+7 (15 Dec 2026)

- In-app updates: when a newer version is published, the app opens on an update screen (what's new, Update now /
  Later). Update now downloads it inside the app, checks it and opens Android's installer: one tap on Install, no
  browser. Later hides it until the next start; with no newer version, or offline, nothing shows.
- The app reads `scharge.sharet.africa/downloads/version.json` (version, build, notes, sha256, APK link) beside the APK.
- This build must be installed by hand once; later builds offer themselves.

## 1.4.0+6 (30 Nov 2026)

- Sysadmins open on two boards: Business Dev (deals to close by stage, replies waiting, demos, onboarding, account
  managers) and OPS (every client's properties: units, occupancy, collections this month, arrears, repairs, how money
  moves, what needs attention). Same numbers as the web dashboard.
- The email sign-in screen tells the scharge team to sign in there with their work email.

## 1.3.0+5 (24 Nov 2026)

- Account managers do every CRM step in the app: add a prospect, edit details (including "do not email"), add
  people, rewrite the email around the problems they chose, ask for feedback, and approve or skip win-back drafts.
- Reach out by email or by their private demo form: the form link goes by WhatsApp or SMS from the phone, is logged,
  and books a check in three working days. A prospect with no email (or who asked not to be emailed) starts on the form.
- Cleaner prospect page: one row of quick actions (Call, WhatsApp, Mail app, Log, Next step), tap the stage to move
  it, Edit / Add a person / Feedback link under the ⋯ menu, and history without repeated labels.

## 1.2.0+4 (24 Nov 2026)

- Account managers send the first email to a prospect from the app: Playbook & email on a prospect shows how to
  approach them and what to sell, then the email (their saved draft or the playbook template) to edit, save or send.
  It goes out under their name, their replies come to the account manager, and a follow-up is booked.

## 1.1.1+3 (19 Nov 2026)

- Screens follow each person's role, decided by the server; a role with no screens sees "Nothing to show for your
  role yet" with Refresh instead of crashing.
- Sales get the CRM screens.
- Repair photos no longer break on empty photo lists.
- Faster: answers kept for 45 seconds, pull to refresh always asks the server.
- Published on scharge.sharet.africa/downloads (scharge-app-arm64.apk, sha256 17a5ea4c…).
