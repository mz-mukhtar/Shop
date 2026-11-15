<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function create(): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('Auth/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $key = 'account-login:'.hash_hmac('sha256', $data['email'], (string) config('app.key'));
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return redirect()->route('login')->withErrors(['email' => 'authui.throttled']);
        }
        RateLimiter::hit($key, 60);
        $account = DB::transaction(function () use ($data): ?User {
            $accounts = User::query()->whereRaw('LOWER(email) = ?', [$data['email']])->orderBy('id')->limit(2)->lockForUpdate()->get();
            $user = $accounts->count() === 1 ? $accounts->first() : null;
            $matches = Hash::check($data['password'], $user?->password ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
            if (! $matches || ! $user?->is_active) {
                return null;
            }
            if (Hash::needsRehash($user->password)) {
                $user->password = $data['password'];
            }
            $user->forceFill(['last_login_at' => now()])->save();

            return $user;
        }, 3);
        if (! $account) {
            return redirect()->route('login')->withErrors(['email' => 'authui.invalid_credentials']);
        }
        RateLimiter::clear($key);
        Auth::guard('web')->login($account);
        $request->session()->regenerate();
        $request->session()->put('auth_version', $account->session_version);
        $request->session()->forget('url.intended');
        Inertia::clearHistory();

        return redirect()->route($account->hasVerifiedEmail() ? 'account.show' : 'verification.notice');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return redirect()->route('home');
    }
}
