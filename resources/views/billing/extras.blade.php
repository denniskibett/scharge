{{-- SMS allowance and AI seats (App\Support\MonthlyExtras): billed on the 1st, taken from settlements when scharge collects. --}}
@php
  $cid = (int) \App\Support\Modules::companyOf(auth()->user());
  $now = \App\Support\MonthlyExtras::forMonth($cid, now('Africa/Nairobi'));
  $seats = \App\Support\MonthlyExtras::aiSeats($cid);
  $people = \Illuminate\Support\Facades\DB::table('users')->where('company_id', $cid)
      ->whereNotIn('id', \Illuminate\Support\Facades\DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->whereIn('roles.name', ['tenant', 'guest'])->select('model_has_roles.model_id'))
      ->orderBy('name')->get(['id', 'name', 'email']);   // staff only: tenants never get AI seats
@endphp
<div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
  <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">SMS and AI assistant</h3>
  <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
    <b>SMS:</b> {{ \App\Support\MonthlyExtras::includedPerUnit() }} per unit per month are included ({{ number_format($now['included']) }} for you this month; {{ number_format($now['sms']) }} sent so far). Each SMS above that is KES {{ rtrim(rtrim(number_format(\App\Support\MonthlyExtras::smsPrice(), 2), '0'), '.') }}.
    <b>AI assistant:</b> KES {{ number_format(\App\Support\MonthlyExtras::seatPrice()) }} per user per month. Both are billed on the 1st and taken from your settlements when scharge collects your rent.
  </p>
  <form method="POST" action="{{ route('billing.ai-seats') }}" class="mt-4 space-y-2">
    @csrf
    <p class="text-xs font-medium text-gray-600 dark:text-gray-400">Who can use the AI assistant</p>
    <div class="grid gap-2 sm:grid-cols-2">
      @foreach ($people as $p)
        <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-800"><input type="checkbox" name="seats[]" value="{{ $p->id }}" @checked(in_array((int) $p->id, $seats, true))> {{ $p->name }} <span class="text-xs text-gray-500">{{ $p->email }}</span></label>
      @endforeach
    </div>
    <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Save AI users</button>
  </form>
</div>
