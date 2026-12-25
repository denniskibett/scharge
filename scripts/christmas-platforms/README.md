# Christmas 2026 email for the platforms without their own send command

Run from the project root on the Mac with `bash scripts/christmas-platform.sh`, one platform at a time. It copies this folder to `/root/christmas-2026` on the
server, where `send.php` reads each platform's live user list (read only) and sends through the server's own mail.
`/root/christmas-2026/sent.log` remembers who was sent what, so nobody gets the same email twice.
Fonts: Boldonse, Schibsted Grotesk, Outfit and Public Sans, SIL Open Font License 1.1 (github.com/google/fonts), Latin letters only.
