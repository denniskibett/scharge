<?php

namespace Tests\Feature;

use App\Mail\ChristmasEmail;
use App\Support\Greeting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class EmailsChristmasTest extends RentSchemaTestCase
{
    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('users', fn (Blueprint $t) => [$t->boolean('status')->nullable(), $t->timestamp('email_verified_at')->nullable()]);
        Schema::dropIfExists('email_opt_outs');
        Schema::dropIfExists('greeting_sends');
        Schema::dropIfExists('greeting_occasions');
        (require base_path('database/migrations/2026_12_25_090000_create_greeting_tables.php'))->up();
        (require base_path('database/migrations/2026_12_25_100000_create_greeting_occasions.php'))->up();
        $this->customer = DB::table('companies')->insertGetId(['name' => 'Kilimani Homes', 'lifecycle' => 'customer']);
    }

    private function person(string $name, ?string $email, array $with = []): int
    {
        return DB::table('users')->insertGetId($with + ['name' => $name, 'email' => $email, 'company_id' => $this->customer, 'status' => 0, 'email_verified_at' => now()]);
    }

    public function test_only_active_customer_users_and_tenants_get_it(): void
    {
        Mail::fake();
        $id = $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $tenant = $this->person('Tenant Otieno', 'tenant@kilimani.co.ke', ['company_id' => null, 'status' => null]);
        DB::table('tenants')->insert(['user_id' => $tenant]);
        $prospect = DB::table('companies')->insertGetId(['name' => 'Cold Lead Ltd', 'lifecycle' => 'prospect']);
        $removed = DB::table('companies')->insertGetId(['name' => 'Gone Ltd', 'lifecycle' => 'customer', 'deleted_at' => now()]);
        $this->person('Cold Lead', 'lead@kilimani.co.ke', ['company_id' => $prospect]);
        $this->person('Gone User', 'gone@kilimani.co.ke', ['company_id' => $removed]);
        $this->person('Contact Only', 'contact@kilimani.co.ke', ['company_id' => null]);
        $this->person('Switched Off', 'off@kilimani.co.ke', ['status' => 1]); // users.status: 1 = inactive
        $this->person('Not Verified', 'unverified@kilimani.co.ke', ['email_verified_at' => null]);
        $made = $this->person('Made Up', 'made.up.1234@tenant.com');
        DB::table('tenants')->insert(['user_id' => $made]);
        $this->person('Test Account', 'test1@kilimani.co.ke');
        $this->person('No Email', null);
        $this->person('Bad Email', 'not-an-email');

        $this->artisan('emails:christmas', ['--send' => true, '--per-minute' => 0])->expectsOutputToContain('1 of them are tenants')->assertSuccessful();
        Mail::assertSentCount(2);
        Mail::assertSent(ChristmasEmail::class, fn ($m) => $m->hasTo('tenant@kilimani.co.ke') && $m->tenant);
        Mail::assertSent(ChristmasEmail::class, function (ChristmasEmail $m) use ($id) {
            if (! $m->hasTo('amina@kilimani.co.ke') || $m->tenant) {
                return false;
            }
            $url = Greeting::unsubscribeUrl($id);
            $m->assertSeeInHtml('alt="Merry Christmas, Amina"', false);
            $m->assertSeeInHtml(e($url), false);

            return $m->headers()->text['List-Unsubscribe'] === '<'.$url.'>';
        });
    }

    public function test_without_send_it_only_counts(): void
    {
        Mail::fake();
        $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $this->artisan('emails:christmas')->expectsOutputToContain('1 verified people still to email')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_the_test_option_sends_both_samples_and_records_nothing(): void
    {
        Mail::fake();
        $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $this->artisan('emails:christmas', ['--test' => 'me@kilimani.co.ke'])->assertSuccessful();
        Mail::assertSentCount(2);
        Mail::assertSent(ChristmasEmail::class, fn ($m) => $m->hasTo('me@kilimani.co.ke'));
        $this->assertDatabaseCount('greeting_sends', 0);
        $this->get(Greeting::unsubscribeUrl(0))->assertOk();
        $this->post(Greeting::unsubscribeUrl(0))->assertOk();
        $this->assertDatabaseCount('email_opt_outs', 0);
    }

    public function test_a_second_run_emails_only_the_people_left(): void
    {
        Mail::fake();
        foreach (['a', 'b', 'c'] as $n) {
            $this->person('Person '.$n, $n.'@kilimani.co.ke');
        }
        $run = ['--send' => true, '--per-minute' => 0, '--limit' => 2];
        $this->artisan('emails:christmas', $run)->expectsOutputToContain('2 sent, 0 failed, 0 skipped (address not usable or unsubscribed), 1 still to email')->assertSuccessful();
        $this->artisan('emails:christmas', $run)->expectsOutputToContain('1 sent, 0 failed, 0 skipped (address not usable or unsubscribed), 0 still to email')->assertSuccessful();
        $this->artisan('emails:christmas', $run)->assertSuccessful();
        Mail::assertSentCount(3);
        foreach (['a', 'b', 'c'] as $n) {
            Mail::assertSent(ChristmasEmail::class, fn ($m) => $m->hasTo($n.'@kilimani.co.ke'));
        }
    }

    public function test_unusable_addresses_do_not_use_up_the_limit(): void
    {
        Mail::fake();
        $this->person('Bad One', 'nope');
        $this->person('Bad Two', 'demo@kilimani.co.ke');
        $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $this->artisan('emails:christmas', ['--send' => true, '--per-minute' => 0, '--limit' => 1])->assertSuccessful();
        Mail::assertSent(ChristmasEmail::class, fn ($m) => $m->hasTo('amina@kilimani.co.ke'));
    }

    public function test_a_failed_email_is_tried_again_next_time(): void
    {
        $id = $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('mail server down'));
        $this->artisan('emails:christmas', ['--send' => true, '--per-minute' => 0])->expectsOutputToContain('0 sent, 1 failed, 0 skipped (address not usable or unsubscribed), 1 still to email')->assertFailed();
        $this->assertDatabaseMissing('greeting_sends', ['user_id' => $id]);
    }

    public function test_it_refuses_to_send_when_mail_only_goes_to_the_log(): void
    {
        config(['mail.default' => 'log']);
        $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $this->artisan('emails:christmas', ['--send' => true, '--per-minute' => 0])->assertFailed();
        $this->assertDatabaseCount('greeting_sends', 0);
    }

    public function test_opening_the_link_changes_nothing_and_the_button_unsubscribes(): void
    {
        Mail::fake();
        $id = $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $url = Greeting::unsubscribeUrl($id);
        $this->get($url)->assertOk()->assertSee('Stop greeting emails?');
        $this->assertFalse(Greeting::optedOut('amina@kilimani.co.ke'));

        $this->post($url)->assertOk()->assertSee('unsubscribed');
        $this->assertTrue(Greeting::optedOut('Amina@Kilimani.co.ke'));
        $this->artisan('emails:christmas', ['--send' => true, '--per-minute' => 0])->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_a_mail_apps_one_click_button_works_and_a_changed_link_does_not(): void
    {
        $id = $this->person('Amina Wanjiru', 'amina@kilimani.co.ke');
        $other = $this->person('Brian Otieno', 'brian@kilimani.co.ke');
        $url = Greeting::unsubscribeUrl($id);
        $this->post(str_replace('/user/'.$id, '/user/'.$other, $url))->assertForbidden();
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('Unsubscribed.');
        $this->assertDatabaseHas('email_opt_outs', ['email' => 'amina@kilimani.co.ke', 'via' => 'one-click']);
        $this->assertDatabaseCount('email_opt_outs', 1);
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, Route::getRoutes()->getByName('email.unsubscribe.go')->excludedMiddleware());
    }
}
