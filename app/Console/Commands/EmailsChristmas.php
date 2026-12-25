<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SendsGreetings;
use App\Mail\ChristmasEmail;
use App\Modules\Users\Models\User;
use App\Support\Greeting;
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
    use SendsGreetings;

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
        if ($to = $this->option('test')) {
            return $this->sample($to, [new ChristmasEmail('Wanjiru', Greeting::unsubscribeUrl(0), true), new ChristmasEmail('Wanjiru', Greeting::unsubscribeUrl(0), false)]);
        }

        return $this->sendToAll(Greeting::CHRISTMAS, fn (User $user, string $unsubscribe, string $seen) => new ChristmasEmail($user->first_name ?: $user->name, $unsubscribe, Greeting::tenants(User::whereKey($user->id))->exists(), $seen));
    }
}
