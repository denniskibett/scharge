<?php

namespace Tests\Feature;

use App\Mail\StaffSignInCode;
use App\Models\User;
use App\Services\KycLog;
use App\Support\TwoFactor;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Staff sign in in two steps (App\Support\TwoFactor); tenants and guests never; the public website stays open. */
class StaffTwoFactorTest extends RentSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::table('users', fn (Blueprint $t) => [$t->text('two_factor_secret')->nullable(), $t->text('two_factor_recovery_codes')->nullable(), $t->timestamp('two_factor_confirmed_at')->nullable()]);
        config(['security.staff_two_factor' => true, 'kyc.guard.log_dir' => sys_get_temp_dir().'/scharge-2fa-test']);
        File::delete(KycLog::path());
        Route::middleware(['web', 'auth'])->get('/_staff-page', fn () => 'staff page');
        Route::middleware(['web'])->get('/_public-page', fn () => 'public page');
    }

    private function person(string $role): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'Amina '.$role, 'email' => $role.uniqid().'@example.test', 'phone' => '0712345678']);
        $roleId = DB::table('roles')->where('name', $role)->value('id') ?? DB::table('roles')->insertGetId(['name' => $role, 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => (new User)->getMorphClass(), 'model_id' => $id]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return User::find($id);
    }

    public function test_the_code_matches_the_rfc_6238_reference(): void
    {
        // RFC 6238 secret "12345678901234567890" (base32 GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ) at T=59 → 287082 (last 6 of 94287082)
        $this->assertSame('287082', TwoFactor::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59));
        $this->assertSame('081804', TwoFactor::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1111111109));
        $this->assertSame(32, strlen(TwoFactor::newSecret()));
    }

    public function test_staff_set_it_up_then_enter_a_code_each_sign_in(): void
    {
        $staff = $this->person('accountant');
        $this->actingAs($staff)->get('/_staff-page')->assertRedirect(route('two-factor.setup'));
        $this->actingAs($staff)->get('/_public-page')->assertOk();   // the website stays open
        $this->actingAs($staff)->get('/two-factor/setup')->assertOk()->assertSee('Set up two-step sign-in');
        $secret = session('two_factor_setup');

        $this->actingAs($staff)->post('/two-factor/setup', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($staff)->post('/two-factor/setup', ['code' => TwoFactor::code($secret)])->assertOk()->assertSee('Two-step sign-in is on');
        $this->assertTrue(TwoFactor::enabled($staff->fresh()));
        $this->actingAs($staff)->get('/_staff-page')->assertOk()->assertSee('staff page');

        // a new sign-in (new session) asks for the code; fetch() calls get a 403 with where to go
        $this->flushSession();
        $this->actingAs($staff->fresh())->get('/_staff-page')->assertRedirect(route('two-factor.challenge'));
        $this->actingAs($staff->fresh())->getJson('/_staff-page')->assertForbidden()->assertJsonPath('redirect', route('two-factor.challenge'));
        $this->actingAs($staff->fresh())->post('/two-factor', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->actingAs($staff->fresh())->post('/two-factor', ['code' => TwoFactor::code($secret)])->assertRedirect();
        $this->actingAs($staff->fresh())->get('/_staff-page')->assertOk();

        $events = array_column(KycLog::read(1), 'event');
        $this->assertContains('2fa.on', $events);
        $this->assertContains('2fa.wrong', $events);
        $this->assertContains('2fa.ok', $events);
        $this->assertStringNotContainsString($secret, File::get(KycLog::path()));
    }

    public function test_tenants_and_guests_are_never_asked_and_it_can_be_switched_off(): void
    {
        $this->actingAs($this->person('tenant'))->get('/_staff-page')->assertOk();
        $this->actingAs($this->person('guest'))->get('/_staff-page')->assertOk();

        config(['security.staff_two_factor' => false]);
        $this->actingAs($this->person('admin'))->get('/_staff-page')->assertOk();
    }

    public function test_the_backup_code_goes_by_email_works_once_and_recovery_codes_work_once(): void
    {
        Mail::fake();
        $staff = $this->person('meter_reader');
        $codes = TwoFactor::confirm($staff, TwoFactor::newSecret());

        $this->actingAs($staff)->from('/two-factor')->post('/two-factor/send')->assertSessionHas('status');
        $sent = null;
        Mail::assertSent(StaffSignInCode::class, function ($m) use ($staff, &$sent) {
            $sent = $m->code;

            return $m->hasTo($staff->email);
        });
        $this->assertTrue(TwoFactor::check($staff->fresh(), $sent));
        $this->assertFalse(TwoFactor::check($staff->fresh(), $sent));   // once

        $this->assertTrue(TwoFactor::check($staff->fresh(), $codes[0]));
        $this->assertFalse(TwoFactor::check($staff->fresh(), $codes[0]));
        $this->assertTrue(TwoFactor::check($staff->fresh(), strtolower($codes[1])));
    }

    public function test_a_sent_code_stops_working_after_five_wrong_tries(): void
    {
        Mail::fake();
        $staff = $this->person('admin');
        TwoFactor::confirm($staff, TwoFactor::newSecret());
        TwoFactor::sendCode($staff);
        $sent = null;
        Mail::assertSent(StaffSignInCode::class, function ($m) use (&$sent) { $sent = $m->code; return true; });
        foreach (range(1, 5) as $i) {
            $wrong = str_pad((string) (((int) $sent + $i) % 1_000_000), 6, '0', STR_PAD_LEFT);
            $this->assertFalse(TwoFactor::checkSentCode($staff, $wrong));
        }
        $this->assertFalse(TwoFactor::checkSentCode($staff, $sent));
    }

    public function test_only_another_sysadmin_can_reset_it(): void
    {
        $boss = $this->person('sysadmin');
        $other = $this->person('property_manager');
        TwoFactor::confirm($other, TwoFactor::newSecret());
        session([TwoFactor::SESSION => now()->timestamp]);

        $this->actingAs($other)->postJson("/users/{$boss->id}/two-factor/reset")->assertForbidden();
        $this->actingAs($boss)->postJson("/users/{$boss->id}/two-factor/reset")->assertForbidden();
        $this->actingAs($boss)->postJson("/users/{$other->id}/two-factor/reset")->assertOk();
        $this->assertFalse(TwoFactor::enabled($other->fresh()));
        $this->assertContains('2fa.reset', array_column(KycLog::read(1), 'event'));
    }

    public function test_the_billing_lock_and_setup_mode_never_block_the_two_step_pages(): void
    {
        foreach (['two-factor', 'two-factor/setup', 'two-factor/send'] as $path) {
            $this->assertTrue(collect(['', ...\App\Modules\CRM\Support\SetupMode::VIEW])->contains(fn ($o) => $o !== '' && ($path === $o || str_starts_with($path, $o.'/'))), $path.' open in setup mode');
            $this->assertTrue(collect(\App\Modules\CRM\Support\SetupMode::CHANGE)->contains(fn ($o) => $path === $o || str_starts_with($path, $o.'/')), $path.' can be posted in setup mode');
            $open = (new \ReflectionClassConstant(\App\Support\BillingLock::class, 'OPEN'))->getValue();
            $this->assertTrue(collect($open)->contains(fn ($o) => $path === $o || str_starts_with($path, $o.'/')), $path.' open while billing is locked');
        }
    }

    public function test_secrets_are_encrypted_and_never_serialised(): void
    {
        $staff = $this->person('admin');
        $secret = TwoFactor::newSecret();
        TwoFactor::confirm($staff, $secret);
        $row = DB::table('users')->find($staff->id);
        $this->assertStringNotContainsString($secret, (string) $row->two_factor_secret);
        $this->assertArrayNotHasKey('two_factor_secret', $staff->fresh()->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $staff->fresh()->toArray());
    }
}
