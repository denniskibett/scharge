<?php

namespace App\Console\Commands\Concerns;

use App\Rules\RealEmail;
use App\Support\Greeting;
use Closure;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

/** How emails:christmas and emails:greeting send: checks, samples, and the paced run that emails nobody twice. */
trait SendsGreetings
{
    /** @param Mailable[] $mails */
    private function sample(string $to, array $mails): int
    {
        if ($why = $this->notReady()) {
            $this->error('Nothing sent. '.$why);

            return self::FAILURE;
        }

        foreach ($mails as $mail) {
            if (! $this->deliver($to, $mail)) {
                $this->error('Not sent: see the log.');

                return self::FAILURE;
            }
        }
        $this->info((count($mails) > 1 ? count($mails).' samples' : 'Sample').' sent to '.$to.'.');

        return self::SUCCESS;
    }

    /** $make(User, unsubscribe URL, seen URL) builds each person's email. */
    private function sendToAll(string $greeting, Closure $make): int
    {
        if ($why = $this->notReady()) {
            $this->error('Nothing sent. '.$why);

            return self::FAILURE;
        }

        $pace = (int) $this->option('per-minute');
        $sent = $failed = $skipped = 0;
        $limit = (int) $this->option('limit');
        // Walks past addresses it can't use, so they never fill up a run
        foreach (Greeting::audience($greeting)->lazyById(100, 'users.id', 'id') as $user) {
            if ($sent + $failed >= $limit) {
                break;
            }
            $send = $this->usable(trim($user->email)) && ! Greeting::optedOut($user->email) ? Greeting::claim($greeting, $user) : null;
            if (! $send) {
                $skipped++;

                continue;
            }
            if ($this->deliver(trim($user->email), $make($user, Greeting::unsubscribeUrl($user->id), Greeting::seenUrl($send)))) {
                $sent++;
            } else {
                Greeting::release($greeting, $user);
                $failed++;
                if ($failed >= 5 && $sent === 0) {
                    $this->error('Stopped: the first 5 emails all failed. Check the mail settings.');

                    break;
                }
            }
            $pace > 0 && usleep((int) (60_000_000 / $pace));
        }
        $this->info("{$sent} sent, {$failed} failed, {$skipped} skipped (address not usable or unsubscribed), ".Greeting::audience($greeting)->count().' still to email.');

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

    private function deliver(string $to, Mailable $mail): bool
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
