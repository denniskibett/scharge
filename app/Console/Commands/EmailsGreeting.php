<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SendsGreetings;
use App\Modules\Users\Models\User;
use App\Support\Greeting;
use App\Support\Occasion;
use Illuminate\Console\Command;
use Illuminate\Mail\Mailable;

/**
 * Any day on the greetings calendar (App\Support\Occasion). App\Support\Greeting says who gets it.
 *
 *   emails:greeting                                   the calendar: every occasion and its next date
 *   emails:greeting madaraka                          how many people it would reach (nothing is sent)
 *   emails:greeting madaraka --test=me@example.com    a sample to that address; nothing is recorded
 *   emails:greeting madaraka --send                   really send, on the day itself, up to --limit; run it again for the rest
 *   emails:greeting closing --send --any-day --set="closing_date=20 December" --set="opening_date=4 January"
 *
 * Staff can also pick a time for it on /admin/greetings: emails:greeting-due then sends it.
 * Who was sent what and who viewed it: /admin/greetings. Nobody gets the same occasion twice in a year.
 */
class EmailsGreeting extends Command
{
    use SendsGreetings;

    protected $signature = 'emails:greeting
        {occasion? : Its key, e.g. madaraka}
        {--test= : Send a sample to this address only}
        {--send : Really send to the users}
        {--any-day : Allow sending on another day than the occasion}
        {--for= : Record it as this greeting, e.g. madaraka-2027 (used by emails:greeting-due)}
        {--set=* : Fill a blank in the wording, e.g. --set="opening_date=4 January"}
        {--limit=200 : Most emails in one run}
        {--per-minute=20 : Sending pace (0 = no pause)}';

    protected $description = 'Send the greeting for a day on the greetings calendar (no occasion = list them)';

    public function handle(): int
    {
        if (! $this->argument('occasion')) {
            $this->table(['Key', 'Occasion', 'Next date', 'On'], Occasion::upcoming()->map(fn ($o) => [$o->key, $o->name,
                $o->next?->format('D j M Y') ?? ($o->audience === 'person' ? "Each person's own date" : 'Set the date'), $o->enabled ? 'yes' : 'no'])->all());

            return self::SUCCESS;
        }
        if (! $o = Occasion::find($this->argument('occasion'))) {
            $this->error('No such occasion. Run emails:greeting to see them all.');

            return self::FAILURE;
        }

        $greeting = $this->option('for') ?: Occasion::greeting($o);
        $extra = ['year' => (int) substr($greeting, -4)];
        foreach ($this->option('set') as $pair) {
            [$name, $value] = explode('=', $pair, 2) + [1 => ''];
            $extra[trim($name)] = trim($value);
        }
        $make = fn (User $user, string $unsubscribe, ?string $seen = null): Mailable => Greeting::mail($o, $user, $extra, $unsubscribe, $seen);

        if ($to = $this->option('test')) {
            // Blanks still open show as {{blank}} in a sample
            return $this->sample($to, [$make(new User(['name' => 'Wanjiru']), Greeting::unsubscribeUrl(0))]);
        }
        if ($why = $this->notSendable($o, $extra)) {
            $this->error('Nothing sent. '.$why);

            return self::FAILURE;
        }
        $this->line(number_format(Greeting::audience($greeting)->count()).' verified people still to email.');
        if (! $this->option('send')) {
            $this->line('Nothing sent. Run with --test=<your email> to see it in your inbox, then --send.');

            return self::SUCCESS;
        }
        $day = Occasion::nearest($o);
        if (! $this->option('any-day') && ! $day?->isSameDay(Occasion::today())) {
            $this->error('Nothing sent. '.$o->name.($day ? ' is on '.$day->format('l j F Y') : ' has no date set for this year').', not today. Add --any-day to send now anyway.');

            return self::FAILURE;
        }

        return $this->sendToAll($greeting, $make);
    }

    private function notSendable(object $o, array $extra): ?string
    {
        if (! $o->enabled) {
            return $o->name.' is switched off on /admin/greetings.';
        }
        if ($o->audience !== 'everyone') {
            return $o->audience === 'staff' ? $o->name.' is for your own staff, not for users.' : $o->name.' falls on a different day for each person, so it can\'t go to everyone.';
        }
        $blanks = Occasion::blanks($o, $extra + ['first_name' => 'x', 'thanks' => 'x']);

        return $blanks ? 'The wording needs: '.implode(', ', $blanks).'. Add --set="'.$blanks[0].'=...".' : null;
    }
}
