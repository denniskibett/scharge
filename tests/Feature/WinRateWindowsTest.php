<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\CRM\Support\WinRateWindows;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** CRM › Campaigns win-rate windows: real responses by weekday and hour, winning send slots and property types. */
class WinRateWindowsTest extends RentSchemaTestCase
{
    private const SYSADMIN = 1;

    private const MANAGER = 2;

    private const CUSTOMER = 3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bareLayout();
        foreach (['crm_profile' => 'json', 'email' => 'string', 'crm_stage' => 'string', 'kind' => 'string', 'reply_pending' => 'boolean'] as $col => $type) {
            Schema::table('companies', fn (Blueprint $t) => $t->{$type}($col)->nullable());
        }
        Schema::create('crm_email_events', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('follow_up_id'), $t->unsignedBigInteger('company_id')->nullable(),
            $t->string('kind'), $t->timestamp('occurred_at'), $t->string('via')->default('direct'), $t->string('ip_prefix')->nullable(), $t->string('country')->nullable(),
            $t->string('region')->nullable(), $t->string('city')->nullable(), $t->string('device')->nullable(), $t->string('os')->nullable(), $t->string('client')->nullable(),
            $t->timestamp('created_at')->nullable()]);
        foreach ([self::SYSADMIN => 'sysadmin', self::MANAGER => 'account_manager', self::CUSTOMER => 'admin'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => ucfirst($role), 'email' => $role.'@example.test']);
            $roleId = DB::table('roles')->insertGetId(['name' => $role, 'guard_name' => 'web']);
            DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => (new User)->getMorphClass(), 'model_id' => $id]);
        }
        $this->travelTo($this->nairobi('2026-11-28 12:00'));   // a UTC clock, as on the server
    }

    private function nairobi(string $at): Carbon
    {
        return Carbon::parse($at, 'Africa/Nairobi')->utc();
    }

    /** A tracked cold email to a new prospect, sent at a Nairobi time. Returns [email id, company id]. */
    private function send(string $company, string $type, string $sentNairobi, string $delivery = 'sent', int $owner = self::SYSADMIN): array
    {
        $companyId = DB::table('companies')->insertGetId(['name' => $company, 'lifecycle' => 'prospect', 'owner_id' => $owner, 'crm_stage' => 'contacted',
            'crm_profile' => json_encode(['property_class' => $type])]);
        $sent = $this->nairobi($sentNairobi);
        $emailId = DB::table('crm_follow_ups')->insertGetId(['company_id' => $companyId, 'assigned_to' => $owner, 'type' => 'email', 'status' => 'done', 'title' => 'Cold email',
            'done_at' => $sent, 'created_at' => $sent, 'updated_at' => $sent,
            'details' => json_encode(['track' => Str::random(24), 'type' => $type, 'delivery' => $delivery, 'to' => Str::slug($company).'@example.test'])]);

        return [$emailId, $companyId];
    }

    private function event(array $email, string $kind, string $atNairobi, string $via = 'direct'): void
    {
        DB::table('crm_email_events')->insert(['follow_up_id' => $email[0], 'company_id' => $email[1], 'kind' => $kind,
            'occurred_at' => $this->nairobi($atNairobi), 'via' => $via, 'created_at' => now()]);
    }

    private function followUp(array $email, string $type, string $atNairobi, array $details = []): void
    {
        $at = $this->nairobi($atNairobi);
        DB::table('crm_follow_ups')->insert(['company_id' => $email[1], 'type' => $type, 'status' => $type === 'demo' ? 'open' : 'done', 'title' => ucfirst($type),
            'done_at' => $type === 'demo' ? null : $at, 'created_at' => $at, 'updated_at' => $at, 'details' => json_encode($details)]);
    }

    private function prospects(): void
    {
        // Tuesday 24 Nov 08:01: a residential prospect opens the demo form at 09:30 and books at 09:35. A scanner
        // following the link 40 s after sending and Apple's background fetch are not people.
        $won = $this->send('Grey Oak Apartments', 'Residential', '2026-11-24 08:01', owner: self::MANAGER);
        $this->event($won, 'click', '2026-11-24 08:01:40');
        $this->event($won, 'open', '2026-11-24 09:00', 'apple');
        $this->event($won, 'click', '2026-11-24 09:30');
        $this->followUp($won, 'demo', '2026-11-24 09:35', ['ref' => 'SC-AB12CD']);
        $this->send('Riverside Court', 'Residential', '2026-11-24 08:11');   // no response
        // Friday 27 Nov 08:01: a short-stay host replies in the evening (Night); its out-of-office is not a reply.
        $replied = $this->send('Coast Stays', 'Short-stay', '2026-11-27 08:01');
        $this->followUp($replied, 'email', '2026-11-27 21:15', ['direction' => 'in', 'from' => 'host@example.test']);
        $this->followUp($replied, 'email', '2026-11-27 08:05', ['direction' => 'in', 'from' => 'host@example.test', 'auto' => true]);
        $this->send('Gone Stays', 'Short-stay', '2026-11-27 08:02', 'bounced');
    }

    public function test_windows_count_real_responses_and_winning_send_slots_by_property_type(): void
    {
        $this->prospects();
        $admin = User::withoutGlobalScopes()->find(self::SYSADMIN);

        $w = WinRateWindows::build($admin);
        $this->assertSame(2, $w['responses']['cells'][2][9]['value'] ?? null);    // Tue 9am: the real click and the demo booking
        $this->assertArrayNotHasKey(8, $w['responses']['cells'][2] ?? []);        // the scanner click at 8am is gone
        $this->assertSame(1, $w['responses']['cells'][5]['night']['value'] ?? null);   // Fri 21:15 reply
        $this->assertArrayNotHasKey(8, $w['responses']['cells'][5] ?? []);        // the automatic reply is not counted
        $this->assertSame(['sent' => 4, 'delivered' => 3, 'won' => 2], array_intersect_key($w['totals'], array_flip(['sent', 'delivered', 'won'])));
        $this->assertSame(['click' => 1, 'demo' => 1, 'reply' => 1], collect($w['totals']['events'])->sortKeys()->all());
        $this->assertEqualsWithDelta(50.0, $w['sendWindows']['cells'][2][8]['value'], 0.01);   // Tue 8am: 1 of 2 residential won
        $this->assertSame(100.0, (float) $w['sendWindows']['cells'][5][8]['value']);           // Fri 8am: 1 of 1 delivered won
        $this->assertNull($w['sendWindows']['best']);   // no slot has 10 emails behind it yet
        $this->assertSame('Tue 9am–10am', WinRateWindows::label($w['responses']['best']));

        $byName = $w['segments']->keyBy('name');
        $this->assertSame([100.0, 50.0], [(float) $byName['Short-stay']['win_rate'], (float) $byName['Residential']['win_rate']]);
        $this->assertSame(50.0, (float) $byName['Short-stay']['bounce_rate']);
        $this->assertSame([1, 0], [$byName['Residential']['demos'], $byName['Residential']['replies']]);
        $this->assertSame('Fri night', WinRateWindows::label($byName['Short-stay']['best']));
        $this->assertSame('Short-stay', $w['segments']->first()['name']);

        $this->assertSame(['Residential'], WinRateWindows::build($admin, 'Residential')['segments']->pluck('name')->all());
        $reply = WinRateWindows::build($admin, null, 90, 'reply')['responses']['cells'];
        $this->assertSame(1, $reply[5]['night']['value']);
        $this->assertArrayNotHasKey(2, $reply);

        // Ten emails in one slot (Mon 10am), three won: now it is the best time to send.
        foreach (range(1, 10) as $i) {
            $e = $this->send('Mall '.$i, 'Commercial', '2026-11-23 10:'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
            if ($i <= 3) {
                $this->event($e, 'click', '2026-11-23 14:00');
            }
        }
        $best = WinRateWindows::build($admin)['sendWindows']['best'];
        $this->assertSame(['day' => 1, 'col' => 10, 'value' => 30.0, 'n' => 10], $best);
        $this->assertSame('Mon 10am–11am', WinRateWindows::label($best));
    }

    public function test_an_account_manager_only_sees_their_own_prospects(): void
    {
        $this->prospects();
        $w = WinRateWindows::build(User::withoutGlobalScopes()->find(self::MANAGER));

        $this->assertSame(1, $w['totals']['sent']);
        $this->assertSame(['Residential'], $w['segments']->pluck('name')->all());
    }

    public function test_the_campaigns_page_shows_the_panel_to_crm_staff_only(): void
    {
        $this->prospects();

        $this->actingAs(User::withoutGlobalScopes()->find(self::SYSADMIN))
            ->get(route('crm.campaigns.index', ['segment' => 'Residential', 'days' => 30, 'kind' => 'click']))->assertOk()
            ->assertSee('Win-rate windows')->assertSee('Property types that win')->assertSee('Tue 9am–10am')
            ->assertDontSee('<span class="font-medium text-gray-900 dark:text-white/90">Short-stay</span>', false);
        $this->get(route('crm.campaigns.index', ['days' => 7, 'kind' => 'nonsense', 'segment' => 'Castles']))->assertOk();   // unknown filters fall back

        $this->actingAs(User::withoutGlobalScopes()->find(self::CUSTOMER))->get(route('crm.campaigns.index'))->assertForbidden();
    }
}
