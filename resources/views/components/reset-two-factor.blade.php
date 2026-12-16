{{-- "Reset two-step sign-in" (lost phone): <x-reset-two-factor :user="$user" />. Sysadmins only, never for themselves,
     only when it is on. POST users.two-factor.reset, then refreshes the page. --}}
@props(['user', 'label' => 'Reset two-step sign-in'])
@if ($user && auth()->user()?->hasRole('sysadmin') && ! $user->is(auth()->user()) && $user->two_factor_confirmed_at)
<button type="button" {{ $attributes->merge(['class' => 'text-sm font-medium text-brand-500 hover:text-brand-600']) }}
        x-data="{ busy: false }" :disabled="busy"
        @click="if (!confirm(@js('Reset two-step sign-in for '.$user->name.'? They will set it up again with their authenticator app at their next sign-in.'))) return;
                busy = true;
                fetch(@js(route('users.two-factor.reset', $user->id)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, Accept: 'application/json' } })
                  .then(r => r.json().then(d => ({ ok: r.ok, d })))
                  .then(({ ok, d }) => { window.dispatchEvent(new CustomEvent('toast', { detail: { type: ok ? 'success' : 'error', message: d.message } })); if (ok) (window.schargeRefresh || (() => location.reload()))(); })
                  .finally(() => busy = false)">
  {{ $label }}
</button>
@endif
