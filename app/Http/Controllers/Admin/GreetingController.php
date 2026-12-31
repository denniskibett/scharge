<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Users\Models\User;
use App\Support\Greeting;
use App\Support\GreetingSchedule;
use App\Support\Occasion;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Greetings: the calendar of days we write to users, the wording of each email, and who was sent and viewed it. Sending is emails:greeting, or a time picked here (GreetingSchedule). */
class GreetingController extends Controller
{
    public function index()
    {
        return view('admin.greetings.index', [
            'occasions' => Occasion::upcoming(), 'schedules' => GreetingSchedule::all(),
            'sends' => DB::table('greeting_sends')->selectRaw('greeting, COUNT(*) as sent, SUM(CASE WHEN views > 0 THEN 1 ELSE 0 END) as viewed, MIN(created_at) as sent_at')
                ->groupBy('greeting')->orderByDesc('sent_at')->get(),
            'optOuts' => DB::table('email_opt_outs')->whereNotIn('via', ['bounced', 'generated'])->count(),
        ]);
    }

    public function edit(string $key)
    {
        return view('admin.greetings.edit', ['o' => $this->occasion($key)]);
    }

    public function update(Request $request, string $key)
    {
        $o = $this->occasion($key);
        $data = $request->validate([
            'subject' => 'required|string|max:150', 'heading' => 'required|string|max:150',
            'body_1' => 'required|string|max:2000', 'body_2' => 'required|string|max:2000', 'date_on' => 'nullable|date_format:Y-m-d',
        ]);
        if ($o->rule !== 'set') {
            unset($data['date_on']);
        }
        DB::table('greeting_occasions')->where('id', $o->id)->update($data + ['enabled' => $request->boolean('enabled'), 'updated_at' => now()]);

        return redirect()->route('admin.greetings.index')->with('success', $o->name.' saved.');
    }

    public function preview(string $key)
    {
        $o = $this->occasion($key);

        return response(Greeting::mail($o, new User(['name' => 'Wanjiru']), ['year' => (int) substr(Occasion::greeting($o), -4)], '#')->render());
    }

    /** Everyone who was sent one greeting (madaraka-2027) and when they viewed it. ?show=viewed|not */
    public function sends(Request $request, string $greeting)
    {
        $all = fn () => DB::table('greeting_sends as s')->where('s.greeting', $greeting);
        abort_unless($all()->exists(), 404);
        $show = in_array($request->query('show'), ['viewed', 'not'], true) ? $request->query('show') : null;

        return view('admin.greetings.sends', [
            'greeting' => $greeting, 'show' => $show, 'sent' => $all()->count(), 'viewed' => $all()->where('s.views', '>', 0)->count(),
            'name' => DB::table('greeting_occasions')->where('key', preg_replace('/-\d{4}$/', '', $greeting))->value('name') ?? $greeting,
            'people' => $all()->leftJoin('users as u', 'u.id', '=', 's.user_id')->select('s.*', 'u.name')
                ->when($show, fn ($q) => $q->where('s.views', $show === 'viewed' ? '>' : '=', 0))
                ->orderByDesc('s.last_viewed_at')->orderBy('s.id')->paginate(50)->withQueryString(),
        ]);
    }

    /** Pick when it goes out, or send yourself a sample first. */
    public function plan(string $key)
    {
        $o = $this->sendable($key);
        $greeting = Occasion::greeting($o);

        return view('admin.greetings.send', [
            'o' => $o, 'greeting' => $greeting, 'day' => Occasion::nearest($o), 'schedule' => $s = GreetingSchedule::find($greeting),
            'people' => Greeting::audience($greeting)->count(), 'already' => DB::table('greeting_sends')->where('greeting', $greeting)->count(),
            'fills' => json_decode($s->fills ?? '[]', true), 'blanks' => $this->blanksIn($o),
        ]);
    }

    public function schedule(Request $request, string $key)
    {
        $o = $this->sendable($key);
        $request->validate(['date' => 'required|date_format:Y-m-d', 'time' => 'required|date_format:H:i', 'agree' => 'accepted']
            + $this->fillRules($o), ['agree.accepted' => 'Tick the box to confirm.']);
        $at = CarbonImmutable::createFromFormat('Y-m-d H:i', $request->input('date').' '.$request->input('time'), Occasion::TIMEZONE)->startOfMinute();
        $day = Occasion::nearest($o);
        $error = match (true) {
            ! $o->enabled => $o->name.' is switched off. Allow it on its Edit page first.',
            $at->lt(now()->subMinutes(5)) => 'Pick a time that has not passed.',
            $day && abs($at->startOfDay()->diffInDays($day)) > 7 => $o->name.' is on '.$day->format('j F Y').'. Pick a time within a week of it.',
            $at->gt(now()->addYear()) => 'Pick a time within a year.',
            default => null,
        };
        $people = Greeting::audience(Occasion::greeting($o))->count();
        $error ??= $people === 0 ? 'There is nobody to send it to.' : null;
        if ($error) {
            return back()->withInput()->withErrors(['date' => $error]);
        }
        $saved = GreetingSchedule::set($o, $at, $people, $request->input('fill', []), $request->user()->id);

        return redirect()->route('admin.greetings.index')->with($saved ? 'success' : 'error', $saved
            ? "{$o->name} will go out on ".$at->format('l j F Y').' at '.$at->format('H:i').' to about '.number_format($people).($people === 1 ? ' person.' : ' people.')
            : "{$o->name} has already gone out, or is going out now.");
    }

    public function cancel(string $key)
    {
        $o = $this->occasion($key);
        $done = GreetingSchedule::cancel(Occasion::greeting($o));

        return redirect()->route('admin.greetings.index')->with($done ? 'success' : 'error', $done ? "{$o->name} will not go out." : "{$o->name} could not be cancelled: it is not waiting to go out.");
    }

    /** The email as people will get it, to the signed-in person only. */
    public function sample(Request $request, string $key)
    {
        $o = $this->sendable($key);
        $request->validate($this->fillRules($o));
        $set = collect($request->input('fill', []))->map(fn ($v, $k) => "$k=$v")->values()->all();
        $ok = Artisan::call('emails:greeting', ['occasion' => $o->key, '--test' => $request->user()->email, '--set' => $set]) === 0;

        return back()->withInput()->with($ok ? 'success' : 'error', $ok ? 'Sample sent to '.$request->user()->email.'.' : 'The sample was not sent. Check the mail settings.');
    }

    /** Greetings that go to everyone on one day. Staff and personal ones (birthdays) are not sent from here. */
    private function sendable(string $key): object
    {
        $o = $this->occasion($key);
        abort_unless($o->audience === 'everyone', 404);

        return $o;
    }

    /** Blanks staff must fill in, e.g. opening_date. */
    private function blanksIn(object $o): array
    {
        return Occasion::blanks($o, ['first_name' => 'x', 'thanks' => 'x', 'year' => 'x']);
    }

    private function fillRules(object $o): array
    {
        return ['fill' => 'array:'.implode(',', $this->blanksIn($o))] + collect($this->blanksIn($o))->mapWithKeys(fn ($b) => ["fill.$b" => 'required|string|max:60'])->all();
    }

    private function occasion(string $key): object
    {
        return Occasion::find($key) ?? abort(404);
    }
}
