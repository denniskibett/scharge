<?php

namespace Tests\Feature;

use App\Modules\CRM\Models\CrmFollowUp;
use App\Modules\CRM\Support\CalendarInvite;
use Illuminate\Support\Facades\DB;

/** The client adds a booked meeting to their calendar from the signed link in our email; nothing internal is in it. */
class MeetingIcsTest extends RentSchemaTestCase
{
    public function test_the_client_gets_a_clean_calendar_file_from_a_signed_link(): void
    {
        config(['crm.calendar_invites' => false]);
        $co = DB::table('companies')->insertGetId(['name' => 'Sterling REIT']);
        $am = DB::table('users')->insertGetId(['name' => 'Waithaka Kammau', 'email' => 'wkamau@sharet.africa', 'phone' => '+254745907070']);
        $task = CrmFollowUp::create(['company_id' => $co, 'assigned_to' => $am, 'created_by' => $am, 'type' => 'demo', 'status' => 'scheduled', 'title' => 'Demo: Sterling REIT (Irene Tumbo)',
            'notes' => 'INTERNAL: 74 units, keen on rent collection', 'due_at' => now()->addDay()->setTime(7, 0),
            'details' => ['location' => 'Online video call: the link comes by email before the meeting', 'client_note' => 'scharge demo for Parkin (74 units)']]);
        $url = CalendarInvite::clientLink($task);
        $res = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8');
        $ics = $res->getContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $ics);
        $this->assertStringContainsString('SUMMARY:scharge demo (Waithaka Kammau)', $ics);
        $this->assertStringContainsString('ORGANIZER;CN=Waithaka Kammau:mailto:wkamau@sharet.africa', $ics);
        $this->assertStringNotContainsString('INTERNAL', $ics, 'no CRM notes');
        $this->assertStringNotContainsString('/crm/', $ics, 'no CRM links');
        $this->get($url.'x')->assertForbidden();
        $task->update(['status' => 'cancelled']);
        $this->get($url)->assertStatus(410);
    }
}
