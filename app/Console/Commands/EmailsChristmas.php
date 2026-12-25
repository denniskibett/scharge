<?php

namespace App\Console\Commands;

use App\Mail\ChristmasEmail;
use App\Modules\Users\Models\User;
use App\Rules\RealEmail;
use App\Support\Greeting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Console\Command;

/**
 * The Christmas greeting to every user (App\Support\Greeting says who).
 *
 *   emails:christmas                        how many people it would reach (nothing is sent)
 *   emails:christmas --test=me@example.com  the tenant and company versions to that address; nothing is recorded
 *   emails:christmas --send                 really send, up to --limit; run it again for the rest
 *
 * Nobody gets it twice, whoever unsubscribed is skipped, and an email that failed is tried again on the next run.
 */
class EmailsChristmas extends Command
{
    protected $signature = 'emails:christmas
        {--test= : Send both samples to this address only}
        {--send : Really send to the users}
        {--limit=200 : Most emails in one run}
        {--per-minute=20 : Sending pace (0 = no pause)}';

    protected $description = 'Send the Christmas greeting to every user (count first, then --test, then --send)';

    public function handle(): int
    {
        $audience = Greeting::audience(Greeting::CHRISTMAS);
        $total = $audience->count();
        $this->line(number_format($total).' verified people still to email.');
        $tenants = Greeting::tenants(clone $audience)->count();
        $this->line(number_format($tenants).' of them are tenants, '.number_format($total - $tenants).' are company users.');

        if (! $this->option('test') && ! $this->option('send')) {
            $this->line('Nothing sent. Run with --test=<your email> to see it in your inbox, then --send.');

            return self::SUCCESS;
        }
        if ($why = $this->notReady()) {
            $this->error('Nothing sent. '.$why);

            return self::FAILURE;
        }

        if ($to = $this->option('test')) {
            $ok = $this->deliver($to, new ChristmasEmail('Wanjiru', Greeting::unsubscribeUrl(0), true))
                && $this->deliver($to, new ChristmasEmail('Wanjiru', Greeting::unsubscribeUrl(0), false));
            $ok ? $this->info('Tenant and company samples sent to '.$to.'.') : $this->error('Not sent: see the log.');

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        $pace = (int) $this->option('per-minute');
        $sent = $failed = $skipped = 0;
        $limit = (int) $this->option('limit');
        // Walks past addresses it can't use, so they never fill up a run
        foreach ($audience->lazyById(100, 'users.id', 'id') as $user) {
            if ($sent + $failed >= $limit) {
                break;
            }
            if (! $this->usable(trim($user->email)) || Greeting::optedOut($user->email) || ! Greeting::claim(Greeting::CHRISTMAS, $user)) {
                $skipped++;

                continue;
            }
            if ($this->deliver(trim($user->email), new ChristmasEmail($user->first_name ?: $user->name, Greeting::unsubscribeUrl($user->id), Greeting::tenants(User::whereKey($user->id))->exists()))) {
                $sent++;
            } else {
                Greeting::release(Greeting::CHRISTMAS, $user);
                $failed++;
                if ($failed >= 5 && $sent === 0) {
                    $this->error('Stopped: the first 5 emails all failed. Check the mail settings.');

                    break;
                }
            }
            $pace > 0 && usleep((int) (60_000_000 / $pace));
        }
        $this->info("{$sent} sent, {$failed} failed, {$skipped} skipped (address not usable or unsubscribed), ".Greeting::audience(Greeting::CHRISTMAS)->count().' still to email.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** The log mailer would mark everyone as sent without emailing them; a localhost address would break every link and picture. */
    private function notReady(): ?string
    {
        if (config('mail.default') === 'log') {
            return 'Email is not set up here (the mailer only writes to the log).';
        }
        if (! app()->runningUnitTests() && in_array(parse_url(url('/'), PHP_URL_HOST), ['localhost', '127.0.0.1'], true)) {
            return 'APP_URL is '.url('/').': the unsubscribe link and pictures would not work.';
        }

        return null;
    }

    /** A well-formed address at a domain that takes mail, not a test or throwaway one. */
    private function usable(string $email): bool
    {
        return Validator::make(['e' => $email], ['e' => ['required', 'email', new RealEmail]])->passes();
    }

    private function deliver(string $to, ChristmasEmail $mail): bool
    {
        try {
            Mail::to($to)->send($mail);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
