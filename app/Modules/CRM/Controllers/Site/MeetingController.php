<?php

namespace App\Modules\CRM\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Modules\CRM\Models\CrmFollowUp;
use App\Modules\CRM\Support\CalendarInvite;
use Illuminate\Http\Request;

/** A meeting the client can add to their calendar, from the signed link in our email (CalendarInvite::clientLink). */
class MeetingController extends Controller
{
    public function ics(Request $request, int $followUp)
    {
        abort_unless($request->hasValidSignature(), 403);
        $task = CrmFollowUp::with(['assignee', 'company'])->findOrFail($followUp);
        abort_if(in_array($task->status, ['cancelled', 'missed'], true) || ! $task->due_at, 410, 'This meeting is no longer on.');

        return response(CalendarInvite::clientIcs($task), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="scharge-meeting-'.$task->due_at->timezone('Africa/Nairobi')->format('Y-m-d-Hi').'.ics"',
        ]);
    }
}
