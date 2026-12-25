<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Users\Models\User;
use App\Support\Greeting;
use App\Support\Occasion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Greetings: the calendar of days we write to users, the wording of each email, and who was sent and viewed it. Sending is emails:greeting. */
class GreetingController extends Controller
{
    public function index()
    {
        return view('admin.greetings.index', [
            'occasions' => Occasion::upcoming(),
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
        return response(Greeting::mail($this->occasion($key), new User(['name' => 'Wanjiru']), ['year' => Occasion::today()->year], '#')->render());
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

    private function occasion(string $key): object
    {
        return Occasion::find($key) ?? abort(404);
    }
}
