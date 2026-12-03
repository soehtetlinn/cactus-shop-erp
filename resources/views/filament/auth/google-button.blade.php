@if (session('auth_error'))
    <div style="margin-bottom:.75rem;padding:.6rem .8rem;border-radius:.5rem;background:#fef2f2;color:#b91c1c;font-size:.875rem;">
        {{ session('auth_error') }}
    </div>
@endif
@if (\App\Http\Controllers\Auth\GoogleController::enabled())
    <div style="margin-top:1rem;text-align:center;">
        <div style="font-size:.8rem;color:#6b7280;margin-bottom:.5rem;">or</div>
        <x-filament::button tag="a" :href="route('auth.google.redirect')" color="gray" outlined style="width:100%;">
            Sign in with Google
        </x-filament::button>
    </div>
@endif
