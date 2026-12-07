<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Modules\CRM\Mail\CrmOutreachEmail;
use App\Modules\CRM\Mail\CrmReplyEmail;
use App\Modules\CRM\Mail\CrmUnsubscribeNotice;
use App\Modules\CRM\Models\CrmFollowUp;
use App\Modules\CRM\Services\OutreachService;
use App\Modules\CRM\Support\EmailTracking;
use App\Modules\CRM\Support\FollowUpEmail;
use App\Modules\CRM\Support\Unsubscribe;
use App\Modules\Users\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Every CRM email to a prospect carries a one-click Unsubscribe; pressing it stops our emails and tells the team. */
class CrmUnsubscribeTest extends RentSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['crm_profile' => 'json', 'email' => 'string', 'crm_stage' => 'string', 'reply_pending' => 'boolean', 'kind' => 'string'] as $col => $type) {
            if (! Schema::hasColumn('companies', $col)) {
                Schema::table('companies', fn (Blueprint $t) => $t->{$type}($col)->nullable());
            }
        }
        foreach (['sysadmin', 'account_manager'] as $r) {
            DB::table('roles')->insertOrIgnore(['name' => $r, 'guard_name' => 'web']);
        }
        DB::table('users')->insert(['id' => 5, 'name' => 'Aggrey Oluoch', 'email' => 'aggrey@example.test', 'phone' => '0700000000']);
        DB::table('users')->insert(['id' => 6, 'name' => 'Dennis Admin', 'email' => 'boss@example.test', 'phone' => '0700000001']);
        DB::table('model_has_roles')->insert(['role_id' => DB::table('roles')->where('name', 'account_manager')->value('id'), 'model_type' => (new User)->getMorphClass(), 'model_id' => 5]);
        DB::table('model_has_roles')->insert(['role_id' => DB::table('roles')->where('name', 'sysadmin')->value('id'), 'model_type' => (new User)->getMorphClass(), 'model_id' => 6]);
        config(['crm.reply_cc' => []]);
        Carbon::setTestNow('2026-11-18 10:00:00'); // Wednesday
    }

    private function emailed(string $name = 'Plain Homes'): int
    {
        $email = 'info@'.strtolower(str_replace(' ', '', $name)).'.test';
        $id = DB::table('companies')->insertGetId(['name' => $name, 'lifecycle' => 'prospect', 'owner_id' => 5, 'crm_stage' => 'contacted',
            'email' => $email, 'crm_profile' => json_encode(['segment' => 'Property Manager / Agency', 'last_emailed_at' => '2026-11-18 10:00:00', 'email_subject' => 'Hello', 'email_body' => 'Hi there'])]);
        CrmFollowUp::create(['company_id' => $id, 'assigned_to' => 5, 'type' => 'email', 'status' => 'done', 'title' => 'Cold email: '.$name.': chasing tenants for rent?',
            'details' => ['to' => $email, 'track' => str_pad((string) $id, 24, 'x'), 'message_id' => 'first-'.$id.'@sharet.africa', 'campaign' => 'RESIDENTIAL 2026-11', 'delivery' => 'sent']]);

        return $id;
    }

    private function prospect(int $id): Company
    {
        return Company::withoutGlobalScopes()->findOrFail($id);
    }

    public function test_the_follow_up_email_carries_the_link_and_one_click_headers(): void
    {
        Mail::fake();
        $id = $this->emailed();
        Carbon::setTestNow('2026-11-24 10:00:00');
        $url = Unsubscribe::url($this->prospect($id), 'info@plainhomes.test');
        $this->assertStringContainsString('/unsubscribe/'.$id.'?', $url);
        $this->assertStringContainsString('signature=', $url);

        $this->artisan('crm:follow-up --send --per-minute=60')->assertSuccessful();
        Mail::assertSent(CrmOutreachEmail::class, function (CrmOutreachEmail $m) use ($url) {
            $headers = $m->headers()->text;
            $this->assertSame('<'.$url.'>', $headers['List-Unsubscribe']);
            $this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
            $this->assertArrayHasKey('In-Reply-To', $headers, 'still in the same thread');
            $m->assertSeeInHtml('Unsubscribe');
            $m->assertSeeInHtml(e($url), false);
            $m->assertSeeInText("Don't want these emails? Unsubscribe: ".$url);

            return $m->hasTo('info@plainhomes.test');
        });
    }

    public function test_answers_to_replies_carry_the_link_too(): void
    {
        $company = $this->prospect($this->emailed());
        $mail = (new CrmReplyEmail('Re: Hello', '<p>Sure, Tuesday works.</p>', User::find(5), $company))->to('info@plainhomes.test');
        $url = Unsubscribe::url($company, 'info@plainhomes.test');
        $mail->assertSeeInHtml(e($url), false);
        $mail->assertSeeInText($url);
        $this->assertSame('<'.$url.'>', $mail->headers()->text['List-Unsubscribe']);
    }

    public function test_get_only_asks_and_post_unsubscribes_and_tells_the_team(): void
    {
        Mail::fake();
        $id = $this->emailed();
        $url = Unsubscribe::url($this->prospect($id), 'info@plainhomes.test');

        $this->get($url)->assertOk()->assertSee('Stop emails from scharge?')->assertSee('Unsubscribe');
        $this->assertNull($this->prospect($id)->profile('do_not_email'), 'a link scanner fetching the page changes nothing');
        Mail::assertNothingSent();

        $this->post($url)->assertOk()->assertSee("You're unsubscribed", false);
        $c = $this->prospect($id);
        $this->assertTrue($c->profile('do_not_email'));
        $this->assertSame('info@plainhomes.test', $c->profile('unsubscribed.email'));
        $this->assertSame('link', $c->profile('unsubscribed.via'));
        $this->assertNull($c->deleted_at, 'not removed from the CRM');
        $this->assertTrue(CrmFollowUp::where('company_id', $id)->where('title', 'Unsubscribed from emails')->exists(), 'logged on the timeline');

        Mail::assertSent(CrmUnsubscribeNotice::class, 1);
        Mail::assertSent(CrmUnsubscribeNotice::class, function (CrmUnsubscribeNotice $m) {
            $this->assertSame('Plain Homes (info@plainhomes.test) unsubscribed from scharge emails', $m->envelope()->subject);

            return $m->hasTo('aggrey@example.test') && $m->hasTo('boss@example.test') && ! $m->hasTo('info@plainhomes.test');
        });
        Mail::assertNotSent(CrmOutreachEmail::class);

        $this->post($url)->assertOk();
        Mail::assertSent(CrmUnsubscribeNotice::class, 1); // pressing again tells nobody twice
        $this->get($url)->assertOk()->assertSee("You're unsubscribed", false);
    }

    public function test_one_click_post_from_a_mail_app_works_without_the_page(): void
    {
        Mail::fake();
        $id = $this->emailed();
        $url = Unsubscribe::url($this->prospect($id), 'info@plainhomes.test');
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, Route::getRoutes()->getByName('site.unsubscribe.go')->excludedMiddleware(),
            'mail apps post with no session or token');

        $this->call('POST', $url, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('Unsubscribed.');
        $this->assertSame('one-click', $this->prospect($id)->profile('unsubscribed.via'));
        Mail::assertSent(CrmUnsubscribeNotice::class, 1);
    }

    public function test_a_forged_or_changed_link_does_nothing(): void
    {
        $id = $this->emailed();
        $other = $this->emailed('Other Homes');
        $url = Unsubscribe::url($this->prospect($id), 'info@plainhomes.test');

        $this->post('/unsubscribe/'.$id.'?e=info%40plainhomes.test')->assertForbidden();
        $this->post(str_replace('/unsubscribe/'.$id.'?', '/unsubscribe/'.$other.'?', $url))->assertForbidden();
        $this->assertNull($this->prospect($id)->profile('do_not_email'));
        $this->assertNull($this->prospect($other)->profile('do_not_email'));
    }

    public function test_once_unsubscribed_campaigns_follow_ups_and_resends_skip_them(): void
    {
        Mail::fake();
        $id = $this->emailed();
        $fresh = DB::table('companies')->insertGetId(['name' => 'Fresh Homes', 'lifecycle' => 'prospect', 'owner_id' => 5, 'crm_stage' => 'new',
            'email' => 'info@freshhomes.test', 'crm_profile' => json_encode(['segment' => 'Property Manager / Agency'])]);
        $ready = fn () => EmailTracking::ready(Company::withoutGlobalScopes())->pluck('id')->all();
        $this->assertContains($fresh, $ready());

        $this->post(Unsubscribe::url($this->prospect($id), 'info@plainhomes.test'))->assertOk();
        $this->post(Unsubscribe::url($this->prospect($fresh), 'info@freshhomes.test'))->assertOk();

        $this->assertNotContains($fresh, $ready(), 'the campaign audience leaves them out');
        Carbon::setTestNow('2026-11-24 10:00:00');
        $this->assertCount(0, FollowUpEmail::due(4), 'no follow-up');
        $this->artisan('crm:follow-up --send --per-minute=60')->assertSuccessful();
        $this->assertNull(app(OutreachService::class)->resend($this->prospect($id), 'info@plainhomes.test', [], 'test'), 'no resend');
        Mail::assertNotSent(CrmOutreachEmail::class);
    }

    public function test_a_staff_test_copy_never_opts_the_prospect_out(): void
    {
        Mail::fake();
        $id = $this->emailed();
        $this->post(Unsubscribe::url($this->prospect($id), 'aggrey@example.test'))->assertOk();
        $this->assertNull($this->prospect($id)->profile('do_not_email'));
        Mail::assertNothingSent();
    }

    public function test_the_teams_copy_of_an_answer_has_no_unsubscribe_link(): void
    {
        $company = $this->prospect($this->emailed());
        $copy = (new CrmReplyEmail('Re: Hello', '<p>Sure, Tuesday works.</p>', User::find(5), $company, [], 'prospect@example.test'))->to('staff@example.test');
        $html = $copy->render();
        $this->assertStringNotContainsString('Unsubscribe', $html);
        $this->assertStringContainsString('Team copy: sent to prospect@example.test', $html);
        $this->assertArrayNotHasKey('List-Unsubscribe', $copy->headers()->text);
    }

    public function test_an_existing_client_gets_the_client_version_without_sales_parts(): void
    {
        $company = $this->prospect($this->emailed());
        $company->forceFill(['lifecycle' => 'customer'])->saveQuietly();
        $mail = (new \App\Modules\CRM\Mail\CrmOutreachEmail('Invoice overdue', '<p>Please pay.</p>', User::find(5), $company->fresh(), null, [], 'scharge accounts'))->to('info@plainhomes.test');
        $html = $mail->render();
        $this->assertStringContainsString('From scharge accounts', $html);
        $this->assertStringContainsString('has a scharge account', $html);
        $this->assertStringNotContainsString('Unsubscribe', $html);
        $this->assertStringNotContainsString('published as the business contact', $html);
        $this->assertStringNotContainsString('2 minutes: your properties', $html, 'no demo button for a client');
        $this->assertArrayNotHasKey('List-Unsubscribe', $mail->headers()->text);
        $this->assertSame('scharge accounts', $mail->envelope()->from->name);
    }
}
