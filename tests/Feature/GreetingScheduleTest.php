<?php

namespace Tests\Feature;

use App\Mail\GreetingEmail;
use App\Modules\Users\Models\User;
use App\Support\Occasion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/** Staff pick when a greeting goes out; emails:greeting-due sends it then. */
class GreetingScheduleTest extends RentSchemaTestCase
{
    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('users', fn (Blueprint $t) => [$t->boolean('status')->nullable(), $t->timestamp('email_verified_at')->nullable()]);
        foreach (['email_opt_outs', 'greeting_sends', 'greeting_occasions', 'greeting_schedules'] as $t) {
            Schema::dropIfExists($t);
        }
        foreach (['2026_12_25_090000_create_greeting_tables', '2026_12_25_100000_create_greeting_occasions', '2026_12_31_120000_create_greeting_schedules'] as $m) {
            (require base_path("database/migrations/$m.php"))->up();
        }
        $this->customer = DB::table('companies')->insertGetId(['name' => 'Kilimani Homes', 'lifecycle' => 'customer']);
        $this->bareLayout();
        $this->travelTo('2027-05-20 09:00:00');
        Mail::fake();
        $id = $this->person('staff@scharge.co.ke');
        $role = DB::table('roles')->insertGetId(['name' => 'sysadmin', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['role_id' => $role, 'model_type' => (new User)->getMorphClass(), 'model_id' => $id]);
        $this->person('amina@kilimani.co.ke');
        $this->actingAs(User::findOrFail($id));
    }

    private function person(string $email): int
    {
        return DB::table('users')->insertGetId(['name' => 'Test Person', 'email' => $email, 'company_id' => $this->customer, 'status' => 0, 'email_verified_at' => now()]);
    }

    private function pick(string $key, string $date, string $time = '08:00', array $with = [])
    {
        return $this->from("/admin/greetings/$key/send")->post("/admin/greetings/$key/send", $with + ['date' => $date, 'time' => $time, 'agree' => '1']);
    }

    private function state(string $greeting): ?string
    {
        return DB::table('greeting_schedules')->where('greeting', $greeting)->value('status');
    }

    public function test_it_goes_out_once_at_the_chosen_nairobi_time(): void
    {
        $this->get('/admin/greetings/madaraka/send')->assertOk()->assertSee('2 people to email')->assertSee('2027-06-01');
        $this->pick('madaraka', '2027-06-01')->assertRedirect('/admin/greetings')->assertSessionHas('success');
        $this->get('/admin/greetings')->assertSee('1 Jun 2027, 08:00');

        $this->travelTo('2027-06-01 04:59:00'); // 07:59 in Nairobi
        $this->artisan('emails:greeting-due')->assertSuccessful();
        Mail::assertNothingSent();
        $this->travelTo('2027-06-01 05:00:00');
        $this->artisan('emails:greeting-due')->expectsOutputToContain('madaraka-2027: 2 sent')->assertSuccessful();
        $this->artisan('emails:greeting-due')->assertSuccessful();
        Mail::assertSentCount(2);
        $this->assertSame('sent', $this->state('madaraka-2027'));
        $this->pick('madaraka', '2027-06-01', '10:00')->assertSessionHasErrors('date'); // nobody left
        $this->get('/admin/greetings/madaraka/send')->assertSee('This greeting has gone out');
        $this->get('/admin/greetings')->assertSee('Sent for 2027');
    }

    public function test_it_can_be_moved_and_cancelled(): void
    {
        $this->pick('madaraka', '2027-06-01');
        $this->pick('madaraka', '2027-06-01', '10:00');
        $this->assertDatabaseCount('greeting_schedules', 1);
        $this->delete('/admin/greetings/madaraka/send')->assertSessionHas('success');
        $this->travelTo('2027-06-01 08:00:00');
        $this->artisan('emails:greeting-due')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertSame('cancelled', $this->state('madaraka-2027'));
    }

    public function test_it_refuses_wrong_times_and_greetings_that_are_not_for_everyone(): void
    {
        $this->pick('madaraka', '2027-05-19')->assertSessionHasErrors('date');
        $this->pick('madaraka', '2027-07-01')->assertSessionHasErrors('date');
        $this->pick('madaraka', '2027-06-01', '08:00', ['agree' => null])->assertSessionHasErrors('agree');
        $this->pick('staff', '2027-06-01')->assertNotFound();
        $this->get('/admin/greetings/birthday/send')->assertNotFound();
        $this->assertDatabaseCount('greeting_schedules', 0);
        $this->actingAs(User::where('email', 'amina@kilimani.co.ke')->first());
        $this->pick('madaraka', '2027-06-01')->assertForbidden();
    }

    public function test_it_stops_when_the_list_has_grown_a_lot_or_the_server_was_down(): void
    {
        $this->pick('madaraka', '2027-06-01');
        foreach (range(1, 30) as $n) {
            $this->person("p{$n}@kilimani.co.ke");
        }
        $this->travelTo('2027-06-01 05:00:00');
        $this->artisan('emails:greeting-due')->expectsOutputToContain('it would reach 32 people, but 2 were expected')->assertSuccessful();
        $this->pick('madaraka', '2027-06-01', '09:00');
        $this->travelTo('2027-06-02 05:00:00');
        $this->artisan('emails:greeting-due')->expectsOutputToContain('the server was not running')->assertSuccessful();
        Mail::assertNothingSent();
        $this->get('/admin/greetings')->assertSee('the server was not running');
    }

    public function test_a_run_that_was_cut_off_carries_on_without_repeats(): void
    {
        $this->pick('madaraka', '2027-06-01');
        $this->travelTo('2027-06-01 05:00:00');
        DB::table('greeting_schedules')->update(['status' => 'sending']);
        DB::table('greeting_sends')->insert(['greeting' => 'madaraka-2027', 'email' => 'amina@kilimani.co.ke', 'user_id' => User::where('email', 'amina@kilimani.co.ke')->value('id'), 'created_at' => now()]);
        $this->artisan('emails:greeting-due')->assertSuccessful();
        Mail::assertSentCount(1);
        Mail::assertSent(GreetingEmail::class, fn ($m) => $m->hasTo('staff@scharge.co.ke'));
        $this->assertSame('sent', $this->state('madaraka-2027'));
    }

    public function test_blanks_are_filled_in_and_a_sample_goes_only_to_me(): void
    {
        DB::table('greeting_occasions')->where('key', 'closing')->update(['date_on' => '2027-06-10']);
        $this->pick('closing', '2027-06-10')->assertSessionHasErrors();
        $fill = ['fill' => ['closing_date' => '10 June', 'opening_date' => '14 June']];
        $this->post('/admin/greetings/closing/sample', $fill)->assertSessionHas('success');
        Mail::assertSentCount(1);
        Mail::assertSent(GreetingEmail::class, fn ($m) => $m->hasTo('staff@scharge.co.ke'));
        $this->pick('closing', '2027-06-10', '08:00', $fill)->assertSessionHas('success');
        $this->travelTo('2027-06-10 05:00:00');
        $this->artisan('emails:greeting-due')->assertSuccessful();
        Mail::assertSent(GreetingEmail::class, fn ($m) => $m->hasTo('amina@kilimani.co.ke') && str_contains($m->render(), '14 June'));
    }

    public function test_new_year_sent_on_31_december_counts_for_the_new_year(): void
    {
        $o = Occasion::find('newyear');
        $this->travelTo('2027-12-31 07:30:00');
        $this->assertSame('newyear-2028', Occasion::greeting($o));
        $this->artisan('emails:greeting', ['occasion' => 'newyear', '--send' => true, '--any-day' => true, '--per-minute' => 0])->assertSuccessful();
        Mail::assertSent(GreetingEmail::class, fn ($m) => str_contains($m->render(), 'good news in 2028'));
        $this->travelTo('2028-01-01 07:30:00');
        $this->assertSame('newyear-2028', Occasion::greeting($o));
        $this->artisan('emails:greeting', ['occasion' => 'newyear', '--send' => true, '--per-minute' => 0])->assertSuccessful();
        Mail::assertSentCount(2);
    }
}
