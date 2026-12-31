<?php

/**
 * New Year 2027 for Sharet Loans, Breve, Imagine Nation, aiyotickets, AiyoInvites and eServiz. Run by run.sh.
 *   php send.php list               who would get each email, in numbers only
 *   php send.php test all you@x.com  a sample of each to that address
 *   php send.php send all            really send; run it again for any that failed
 */
const DIR = __DIR__;
const FROM = 'noreply@sharet.africa';   // the address the server already sends from
const REPLY = 'support@sharet.africa';

// match: the website, or the database when several websites share a name. Imagine Nation writes to Breve's users.
$platforms = [
    'loans' => ['name' => 'Sharet Loans', 'match' => '/loans?\./', 'email' => 'sharet', 'font' => 'boldonse', 'size' => 25, 'line' => 1.55, 'ink' => 'F4F4F0', 'paper' => '0A0A0C',
        'swap' => ['Happy New Year from Sharet<' => 'Happy New Year from Sharet Loans<', 'trusting Sharet with your payments' => 'choosing Sharet Loans', 'The Sharet team' => 'The Sharet Loans team', 'a Sharet account' => 'a Sharet Loans account']],
    'breve' => ['name' => 'Breve', 'match' => '/breve/', 'font' => 'schibstedgrotesk', 'size' => 30, 'line' => 1.2, 'ink' => '101828', 'paper' => 'FFFFFF'],
    'imaginenation' => ['name' => 'Imagine Nation', 'match' => '/breve/', 'font' => 'schibstedgrotesk', 'size' => 32, 'line' => 1.15, 'ink' => '0A0A0A', 'paper' => 'FFFFFF'],
    'aiyotickets' => ['name' => 'aiyotickets', 'match' => '/^(www\.)?aiyotickets\.com$/', 'db' => 'aiyo_tickets', 'font' => 'outfit', 'size' => 32, 'line' => 1.2, 'ink' => '1B1424', 'paper' => 'FFFFFF'],
    'aiyoinvites' => ['name' => 'AiyoInvites', 'match' => '/^invites\.aiyotickets\.com$/', 'db' => 'invi_main', 'font' => 'outfit', 'size' => 31, 'line' => 1.2, 'ink' => '1B1424', 'paper' => 'FFFFFF'],
    'eserviz' => ['name' => 'eServiz', 'match' => '/^eserviz\./', 'db' => 'eser_main', 'font' => 'publicsans', 'size' => 30, 'line' => 1.2, 'ink' => '0B1F17', 'paper' => 'FFFFFF'],
];

function stop(string $why): never
{
    fwrite(STDERR, $why."\n");
    exit(1);
}

function rows(string $sql): array
{
    $p = proc_open(['mysql', '-N', '-B', '--default-character-set=utf8mb4', '-e', 'SET SESSION TRANSACTION READ ONLY; '.$sql], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    $out = stream_get_contents($pipes[1]);
    if (proc_close($p) !== 0) {
        stop('Could not read the database: stopped.');
    }

    return array_map(fn ($l) => explode("\t", $l), array_values(array_filter(explode("\n", $out), 'strlen')));
}

/** Database => websites, from the DB_DATABASE line of each .env. */
function sites(): array
{
    $sites = [];
    foreach (['/home/*/.env', '/home/*/*/.env', '/home/*/*/*/.env'] as $glob) {
        foreach (glob($glob) ?: [] as $env) {
            if (preg_match('/^DB_DATABASE=["\']?([A-Za-z0-9_]+)["\']?\s*$/m', (string) file_get_contents($env), $m)) {
                $sites[$m[1]][explode('/', $env)[2]] = true;
            }
        }
    }

    return array_map('array_keys', $sites);
}

/** Verified people with a real address whose account is not closed or switched off: email => first name. */
function people(string $db): array
{
    $cols = array_column(rows("SELECT column_name FROM information_schema.columns WHERE table_schema='$db' AND table_name='users'"), 0);
    $has = fn ($c) => in_array($c, $cols, true);
    if (! $has('email') || ! $has('email_verified_at')) {
        return [];
    }
    $where = ["email_verified_at IS NOT NULL", "email LIKE '%_@_%._%'"];
    $has('deleted_at') && $where[] = 'deleted_at IS NULL';
    $has('frozen_at') && $where[] = 'frozen_at IS NULL';
    $has('is_business_wallet') && $where[] = 'is_business_wallet = 0';
    $has('is_active') && $where[] = 'is_active = 1';
    $has('onboarding_status') && $where[] = "COALESCE(onboarding_status,'') NOT IN ('rejected','suspended')";
    $has('status') && $where[] = "LOWER(CAST(COALESCE(status,'') AS CHAR)) NOT IN ('inactive','suspended','blocked','banned','disabled','rejected','closed'".($db === 'shar_main' ? ",'0'" : '').')';
    $name = $has('first_name') && $has('name') ? "COALESCE(NULLIF(first_name,''),name,'')" : ($has('first_name') ? "COALESCE(first_name,'')" : ($has('name') ? "COALESCE(name,'')" : "''"));
    $people = [];
    foreach (rows("SELECT LOWER(TRIM(email)), $name FROM `$db`.users WHERE ".implode(' AND ', $where).' ORDER BY id') as $r) {
        if (filter_var($r[0], FILTER_VALIDATE_EMAIL) && ! preg_match('/@(tenant\.com|example\..+|.+\.test)$/', $r[0])) {
            $people[$r[0]] ??= first((string) ($r[1] ?? ''));
        }
    }

    return $people;
}

/** Addresses the mail log says do not exist, and that never accepted an email. */
function gone(): array
{
    $bad = $ok = [];
    foreach (array_merge(glob('/var/log/maillog*') ?: [], glob('/var/log/mail.log*') ?: []) as $file) {
        $in = @gzopen($file, 'r'); // reads plain files too
        while ($in && ($line = gzgets($in)) !== false) {
            if (preg_match('/postfix\/smtp\[.* to=<([^>]+)>,.* dsn=([0-9.]+), status=(sent|bounced)/', $line, $m)) {
                $m[3] === 'sent' ? $ok[strtolower($m[1])] = true : (in_array($m[2], ['5.1.1', '5.1.2', '5.4.4'], true) && $bad[strtolower($m[1])] = true);
            }
        }
    }

    return array_diff_key($bad, $ok);
}

function first(string $name): string
{
    $first = preg_split('/\s+/u', trim($name))[0] ?? '';
    if ($first === '' || str_contains($first, '@') || ! preg_match('/^\p{L}/u', $first)) {
        return 'there';
    }

    return $first === mb_strtoupper($first) || $first === mb_strtolower($first) ? mb_convert_case($first, MB_CASE_TITLE) : $first;
}

/** The headline as a PNG in the company font, since Gmail ignores web fonts. Null: the template keeps it as text. */
function headline(string $text, array $p): ?array
{
    $font = DIR.'/fonts/'.$p['font'].'.ttf';
    if (! function_exists('imagettftext') || ! preg_match('/^[\x{20}-\x{7E}\x{A0}-\x{17F}\x{2013}\x{2014}\x{2018}-\x{201D}\x{2026}]+$/u', $text)) {
        return null;
    }
    $measure = fn (string $s, float $pt) => ($b = imagettfbbox($pt, 0, $font, $s))[2] - $b[0];
    $max = 900; // 300px, drawn three times larger
    $pt = $p['size'] * 3 * 0.75;
    $widest = max(array_map(fn ($w) => $measure($w, $pt), explode(' ', $text)));
    $pt *= min(1, $max / $widest * 0.98);
    $lines = [''];
    foreach (explode(' ', $text) as $word) {
        $try = trim(end($lines).' '.$word);
        if (end($lines) !== '' && $measure($try, $pt) > $max) {
            $lines[] = $word;
        } else {
            $lines[array_key_last($lines)] = $try;
        }
    }
    $px = $pt / 0.75;
    $step = (int) round($px * $p['line']);
    $tall = imagettfbbox($pt, 0, $font, 'ÁÅg');
    $top = (int) ceil(-$tall[7]);
    $width = min($max, max(array_map(fn ($l) => $measure($l, $pt), $lines))) + 12;
    $image = imagecreate($width, $step * (count($lines) - 1) + $top + (int) ceil($tall[1]) + 6);
    imagecolorallocate($image, ...sscanf($p['paper'], '%2x%2x%2x'));
    $ink = imagecolorallocate($image, ...sscanf($p['ink'], '%2x%2x%2x'));
    foreach ($lines as $i => $line) {
        imagettftext($image, $pt, 0, -imagettfbbox($pt, 0, $font, $line)[0], $top + $i * $step, $ink, $font, $line);
    }
    ob_start();
    imagepng($image, null, 9);

    return [(string) ob_get_clean(), intdiv($width, 3)];
}

function message(string $key, array $p, string $to, string $first): string
{
    $swap = ($p['swap'] ?? []);
    $html = strtr(file_get_contents(DIR.'/emails/'.($p['email'] ?? $key).'.html'), $swap);
    $text = strtr(file_get_contents(DIR.'/emails/'.($p['email'] ?? $key).'.txt'), $swap);
    $subject = $p['subject'] ?? 'Happy New Year from '.$p['name'];
    $unsubscribe = 'mailto:'.REPLY.'?subject='.rawurlencode('Unsubscribe from '.$p['name']);
    $heading = ($p['heading'] ?? 'Happy New Year, ').$first;
    $safe = htmlspecialchars($heading, ENT_QUOTES);
    $parts = [];
    if ($drawn = headline($heading, $p)) {
        $parts['headline.png'] = $drawn[0];
        $html = preg_replace_callback('#(<h1[^>]*>).*?</h1>#s', fn ($m) => $m[1].'<img src="cid:headline.png" width="'.$drawn[1].'" alt="'.$safe.'" style="display:block;width:'.$drawn[1].'px;max-width:100%;height:auto;border:0"></h1>', $html);
    }
    $html = strtr($html, ['{{first_name}}' => htmlspecialchars($first, ENT_QUOTES), '{{unsubscribe_url}}' => $unsubscribe, '{{year}}' => '2027']);
    $text = strtr($text, ['{{first_name}}' => $first, '{{unsubscribe_url}}' => 'write to '.REPLY, '{{year}}' => '2027']);
    $html = preg_replace_callback('#\{\{image_base_url\}\}/([a-z0-9-]+\.png)#', function ($m) use (&$parts) {
        $parts[$m[1]] = file_get_contents(DIR.'/img/'.$m[1]);

        return 'cid:'.$m[1];
    }, $html);
    if (str_contains($html.$text, '{{')) {
        throw new RuntimeException('A blank was not filled in.');
    }

    $a = 'a'.bin2hex(random_bytes(12));
    $b = 'b'.bin2hex(random_bytes(12));
    $body = fn ($type, $s) => "Content-Type: $type; charset=utf-8\nContent-Transfer-Encoding: base64\n\n".rtrim(chunk_split(base64_encode($s), 76, "\n"))."\n";
    $out = 'From: "'.$p['name'].'" <'.FROM.">\nReply-To: ".REPLY."\nTo: <$to>\nSubject: $subject\nDate: ".date('r')."\nMessage-ID: <".bin2hex(random_bytes(16))."@sharet.africa>\nMIME-Version: 1.0\nList-Unsubscribe: <$unsubscribe>\n"
        ."Content-Type: multipart/related; type=\"multipart/alternative\"; boundary=\"$a\"\n\n--$a\nContent-Type: multipart/alternative; boundary=\"$b\"\n\n--$b\n".$body('text/plain', $text)."--$b\n".$body('text/html', $html)."--$b--\n";
    foreach ($parts as $name => $png) {
        $out .= "--$a\nContent-Type: image/png; name=\"$name\"\nContent-Transfer-Encoding: base64\nContent-ID: <$name>\nContent-Disposition: inline; filename=\"$name\"\n\n".rtrim(chunk_split(base64_encode($png), 76, "\n"))."\n";
    }

    return $out."--$a--\n";
}

function deliver(string $to, string $message): bool
{
    $p = proc_open([getenv('SENDMAIL') ?: '/usr/sbin/sendmail', '-i', '-f', FROM, '--', $to], [0 => ['pipe', 'r'], 1 => STDERR, 2 => STDERR], $pipes);
    @fwrite($pipes[0], $message); // a refused address closes the pipe early: the exit code says so
    fclose($pipes[0]);

    return proc_close($p) === 0;
}

$mode = $argv[1] ?? 'list';
if ($mode !== 'list') {
    $only = $argv[2] ?? '';
    $only === 'all' || isset($platforms[$only]) || stop('Name one platform: '.implode(', ', array_keys($platforms)).'.');
    $platforms = $only === 'all' ? $platforms : [$only => $platforms[$only]];
}
if ($mode === 'test') {
    $to = filter_var($argv[3] ?? '', FILTER_VALIDATE_EMAIL) ?: stop('Add your own email address.');
    foreach ($platforms as $key => $p) {
        deliver($to, message($key, $p, $to, 'Dennis')) || stop('The sample could not be sent.');
        echo $p['name'], " sample sent to $to.\n";
    }
    exit;
}
in_array($mode, ['list', 'send'], true) || stop('Use list, test or send.');

$lock = fopen(DIR.'/lock', 'c');
flock($lock, LOCK_EX | LOCK_NB) || stop('Already running.');
$log = DIR.'/sent.log';
$done = is_file($log) ? array_flip(file($log, FILE_IGNORE_NEW_LINES)) : [];
$databases = array_column(rows("SELECT DISTINCT table_schema FROM information_schema.columns WHERE table_name='users' AND column_name='email' AND table_schema REGEXP '^[A-Za-z0-9_]+$'"), 0);
$sites = sites();
$gone = gone();
$plan = [];
$total = 0;
printf("%-16s %-34s %-20s %8s %12s\n", 'PLATFORM', 'WEBSITE', 'DATABASE', 'PEOPLE', 'STILL TO GO');
foreach ($platforms as $key => $p) {
    $dbs = array_values(array_filter($databases, fn ($db) => ($p['db'] ?? $db) === $db && preg_grep($p['match'], $sites[$db] ?? [])));
    $people = [];
    foreach ($dbs as $db) {
        $people += people($db);
    }
    $people = array_diff_key($people, $gone);
    $todo = array_filter($people, fn ($e) => ! isset($done["$key\t$e"]), ARRAY_FILTER_USE_KEY);
    $plan[$key] = $todo;
    $total += count($todo);
    $where = array_unique(array_merge([], ...array_map(fn ($db) => $sites[$db], $dbs)));
    printf("%-16s %-34s %-20s %8d %12d\n", $key, implode(',', $where) ?: 'NOT FOUND', implode(',', $dbs) ?: '-', count($people), count($todo));
}
echo "$total emails to send.\n";
if ($mode === 'list') {
    exit;
}

$sent = $failed = 0;
foreach ($plan as $key => $todo) {
    foreach ($todo as $to => $first) {
        if (deliver($to, message($key, $platforms[$key], $to, $first))) {
            file_put_contents($log, "$key\t$to\n", FILE_APPEND);
            $sent++;
        } else {
            $failed++;
        }
        usleep((int) (getenv('PAUSE_MS') ?: 3000) * 1000);
    }
}
echo "$sent sent, $failed failed.\n";
exit($failed ? 1 : 0);
