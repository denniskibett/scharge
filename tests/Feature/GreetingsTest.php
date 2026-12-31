<?php

namespace Tests\Feature;

use App\Mail\ChristmasEmail;
use App\Mail\GreetingEmail;
use App\Modules\Users\Models\User;
use App\Support\Greeting;
use App\Support\Occasion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class GreetingsTest extends RentSchemaTestCase
{
    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('users', fn (Blueprint $t) => [$t->boolean('status')->nullable(), $t->timestamp('email_verified_at')->nullable()]);
        foreach (['email_opt_outs', 'greeting_sends', 'greeting_occasions', 'greeting_schedules'] as $t) {
            Schema::dropIfExists($t);
        }
        (require base_path('database/migrations/2026_12_25_090000_create_greeting_tables.php'))->up();
        (require base_path('database/migrations/2026_12_25_100000_create_greeting_occasions.php'))->up();
        (require base_path('database/migrations/2026_12_31_120000_create_greeting_schedules.php'))->up();
        $this->customer = DB::table('companies')->insertGetId(['name' => 'Kilimani Homes', 'lifecycle' => 'customer']);
        $this->bareLayout();
    }

    private function person(string $name, string $email): int
    {
        return DB::table('users')->insertGetId(['name' => $name, 'email' => $email, 'company_id' => $this->customer, 'status' => 0, 'email_verified_at' => now()]);
    }

    private function asAdmin(): void
    {
        $id = $this->person('Staff Member', 'staff@scharge.co.ke');
        $role = DB::table('roles')->insertGetId(['name' => 'sysadmin', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['role_id' => $role, 'model_type' => (new User)->getMorphClass(), 'model_id' => $id]);
        $this->actingAs(User::findOrFail($id));
    }

    public function test_dates_are_worked_out_for_any_year(): void
    {
        $on = fn (string $key, int $year) => Occasion::dateIn(Occasion::find($key), $year)?->toDateString();
        $this->assertSame(['2027-03-26', '2027-03-29', '2028-04-14', '2030-04-22'], [$on('goodfriday', 2027), $on('easter', 2027), $on('goodfriday', 2028), $on('easter', 2030)]);
        $this->assertSame(['2027-05-09', '2027-06-20', '2027-10-04', '2027-03-05'], [$on('mothers', 2027), $on('fathers', 2027), $on('service', 2027), $on('staff', 2027)]);
        $this->assertSame(['2027-06-01', '2031-12-12'], [$on('madaraka', 2027), $on('jamhuri', 2031)]);
        // Idd is typed in each year: known for 2027, not guessed for 2028. Birthdays have no one date.
        $this->assertSame(['2027-03-10', null, null], [$on('eidfitr', 2027), $on('eidfitr', 2028), $on('birthday', 2027)]);
        $this->assertSame(28, Occasion::upcoming()->count());
    }

    public function test_every_occasion_renders_with_its_own_picture_and_no_blanks_left(): void
    {
        foreach (Occasion::upcoming() as $o) {
            $this->assertFileExists(public_path("images/email/greetings/{$o->key}.png"));
            $mail = Greeting::mail($o, new User(['name' => 'Amina Wanjiru']), ['year' => 2027, 'opening_date' => '4 January', 'closing_date' => '20 December', 'years' => '2 years', 'age' => 5], 'https://example.com/u/1', 'https://example.com/seen.gif');
            $mail->assertSeeInHtml('https://example.com/seen.gif');
            $mail->assertSeeInHtml('https://example.com/u/1');
            $mail->assertDontSeeInHtml('{{', false);
            $mail->assertDontSeeInText('{{');
            $mail->assertSeeInText('https://example.com/u/1');
        }
    }

    public function test_it_sends_only_on_the_day_and_never_twice(): void
    {
        Mail::fake();
        $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $send = ['occasion' => 'madaraka', '--send' => true, '--per-minute' => 0];

        $this->travelTo('2027-05-31 09:00:00');
        $this->artisan('emails:greeting', $send)->expectsOutputToContain('Madaraka Day is on Tuesday 1 June 2027')->assertFailed();
        Mail::assertNothingSent();
        $this->travelTo('2027-05-31 22:30:00'); // already 1 June in Nairobi
        $this->artisan('emails:greeting', ['occasion' => 'madaraka'])->expectsOutputToContain('1 verified people still to email')->assertSuccessful();
        Mail::assertNothingSent();
        $this->artisan('emails:greeting', $send)->assertSuccessful();
        $this->artisan('emails:greeting', $send)->assertSuccessful();
        Mail::assertSentCount(1);
        $this->assertDatabaseHas('greeting_sends', ['greeting' => 'madaraka-2027', 'email' => 'amina@kilimani.co.ke', 'views' => 0]);
    }

    public function test_it_refuses_what_should_not_go_to_everyone(): void
    {
        Mail::fake();
        $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $go = fn (string $key, array $with = []) => $this->artisan('emails:greeting', $with + ['occasion' => $key, '--send' => true, '--any-day' => true, '--per-minute' => 0]);
        $go('staff')->expectsOutputToContain('for your own staff')->assertFailed();
        $go('birthday')->expectsOutputToContain('different day for each person')->assertFailed();
        $go('closing')->expectsOutputToContain('closing_date, opening_date')->assertFailed();
        $go('nonsense')->assertFailed();
        DB::table('greeting_occasions')->where('key', 'labour')->update(['enabled' => false]);
        $go('labour')->expectsOutputToContain('switched off')->assertFailed();
        Mail::assertNothingSent();
        $go('closing', ['--set' => ['closing_date=20 December', 'opening_date=4 January']])->assertSuccessful();
        Mail::assertSent(GreetingEmail::class, fn ($m) => str_contains($m->render(), 'closes on 20 December and opens again on 4 January'));
    }

    public function test_opening_the_email_records_the_view(): void
    {
        Mail::fake();
        $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $this->artisan('emails:christmas', ['--send' => true, '--per-minute' => 0])->assertSuccessful();
        $send = DB::table('greeting_sends')->first();
        $this->assertNull($send->first_viewed_at);
        Mail::assertSent(ChristmasEmail::class, fn ($m) => str_contains($m->render(), e(Greeting::seenUrl($send->id))));

        $this->get("/email/seen/{$send->id}.gif")->assertForbidden(); // not signed: nobody can fake views
        $this->get(Greeting::seenUrl($send->id))->assertOk()->assertHeader('Content-Type', 'image/gif');
        $first = DB::table('greeting_sends')->first();
        $this->travel(1)->hours();
        $this->get(Greeting::seenUrl($send->id))->assertOk();
        $row = DB::table('greeting_sends')->first();
        $this->assertSame(2, (int) $row->views);
        $this->assertSame($first->first_viewed_at, $row->first_viewed_at);
        $this->assertNotSame($first->last_viewed_at, $row->last_viewed_at);
    }

    public function test_staff_see_who_viewed_it_and_edit_the_wording(): void
    {
        $id = $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $this->get('/admin/greetings')->assertRedirect();
        $this->actingAs(User::findOrFail($id))->get('/admin/greetings')->assertForbidden();

        $this->asAdmin();
        foreach ([['amina@kilimani.co.ke', 1, now()], ['otieno@kilimani.co.ke', 0, null]] as [$email, $views, $at]) {
            DB::table('greeting_sends')->insert(['greeting' => 'madaraka-2027', 'email' => $email, 'user_id' => $id, 'created_at' => now(), 'views' => $views, 'first_viewed_at' => $at, 'last_viewed_at' => $at]);
        }
        $this->get('/admin/greetings')->assertOk()->assertSee('1 (50%)')->assertSee('Mashujaa Day');
        $this->get('/admin/greetings/sent/madaraka-2027')->assertOk()->assertSee('1 of 2 people have viewed it')->assertSee('otieno@kilimani.co.ke');
        $this->get('/admin/greetings/sent/madaraka-2027?show=viewed')->assertSee('amina@kilimani.co.ke')->assertDontSee('otieno@kilimani.co.ke');
        $this->get('/admin/greetings/sent/madaraka-2031')->assertNotFound();
        $this->get('/admin/greetings/eidfitr/preview')->assertOk()->assertSee('Eid Mubarak, Wanjiru');
        $this->get('/admin/greetings/eidfitr/edit')->assertOk()->assertSee('2027-03-10')->assertSee('{{first_name}}', false);
        $this->put('/admin/greetings/eidfitr', ['subject' => 'Eid Mubarak', 'heading' => 'Eid Mubarak', 'body_1' => 'One', 'body_2' => 'Two', 'date_on' => '2028-02-27'])->assertRedirect('/admin/greetings');
        $o = Occasion::find('eidfitr');
        $this->assertSame(['Eid Mubarak', '2028-02-27', 0], [$o->subject, substr($o->date_on, 0, 10), (int) $o->enabled]);
    }
}
