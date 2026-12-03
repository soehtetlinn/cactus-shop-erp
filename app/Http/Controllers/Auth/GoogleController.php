<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * "Sign in with Google".
 * - An existing user (matched by Google id, then by email) is linked and signed in.
 * - A new Google account is saved as pending (role Viewer) and cannot enter
 *   until an Admin approves it on Settings → Users.
 * - Email/password login keeps working alongside this.
 */
class GoogleController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(): RedirectResponse
    {
        if (! self::enabled()) {
            return $this->fail('Google sign-in is not set up yet (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET are empty).');
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        if (! self::enabled()) {
            return $this->fail('Google sign-in is not set up yet.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            Log::warning('Google sign-in failed: '.$e->getMessage());

            return $this->fail('Google sign-in was cancelled or failed. Please try again.');
        }

        $email = Str::lower((string) $google->getEmail());
        if ($email === '' || ($google->user['email_verified'] ?? true) === false) {
            return $this->fail('Your Google account has no verified email address.');
        }

        $user = User::where('google_id', $google->getId())->first()
            ?? User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            $user = User::create([
                'name' => $google->getName() ?: Str::before($email, '@'),
                'email' => $email,
                'password' => null,
                'status' => User::PENDING,
            ]);
            $user->assignRole('Viewer');
        }

        $user->forceFill([
            'google_id' => $google->getId(),
            'avatar_url' => $google->getAvatar(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        if ($user->status === User::DISABLED) {
            return $this->fail('This account is disabled. Ask the shop Admin.');
        }

        if (! $user->canAccessPanel(filament()->getPanel('admin'))) {
            return redirect()->route('auth.pending');
        }

        Auth::login($user, remember: true);
        request()->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(filament()->getPanel('admin')->getUrl());
    }

    public function pending(): View
    {
        return view('auth.pending');
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->to(filament()->getPanel('admin')->getLoginUrl())->with('auth_error', $message);
    }
}
