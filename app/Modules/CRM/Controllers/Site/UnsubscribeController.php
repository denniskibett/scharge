<?php

namespace App\Modules\CRM\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\CRM\Services\UnsubscribeService;
use App\Modules\CRM\Support\Unsubscribe;
use Illuminate\Http\Request;

/**
 * Public, signed /unsubscribe/{company}?e=… from the footer of every CRM email (Support\Unsubscribe).
 * GET only shows a confirm page, so mail scanners that fetch links never unsubscribe anyone; the button POSTs.
 * Mail apps' own unsubscribe button POSTs "List-Unsubscribe=One-Click" (RFC 8058) to the same URL without the page.
 */
class UnsubscribeController extends Controller
{
    public function show(Request $request, int $company)
    {
        $c = $this->company($company);

        return response()->view('home.unsubscribe', [
            'company' => $c, 'email' => $this->email($request), 'done' => (bool) Unsubscribe::of($c),
            'action' => $request->fullUrl(),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request, int $company, UnsubscribeService $service)
    {
        $c = $this->company($company);
        $oneClick = trim((string) $request->input('List-Unsubscribe')) === 'One-Click';
        $service->unsubscribe($c, $this->email($request), $oneClick ? 'one-click' : 'link');
        if ($oneClick) {
            return response('Unsubscribed.', 200)->header('Content-Type', 'text/plain');
        }

        return response()->view('home.unsubscribe', ['company' => $c->fresh() ?? $c, 'email' => $this->email($request), 'done' => true, 'action' => null])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function company(int $id): Company
    {
        // Prospects and removed companies too: anyone we emailed can unsubscribe.
        return Company::withoutGlobalScopes(['customers', 'not_deleted'])->findOrFail($id);
    }

    private function email(Request $request): ?string
    {
        $email = strtolower(trim((string) $request->query('e')));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
