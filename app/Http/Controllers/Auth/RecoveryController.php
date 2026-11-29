<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RecoveryRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\AccountLinks;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RecoveryController extends Controller
{
    public function create(): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('Auth/ForgotPassword');
    }

    public function store(RecoveryRequest $request, AccountLinks $links): RedirectResponse
    {
        $links->sendReset($request->validated('email'));

        return redirect()->route('password.request')->with('status', 'authui.recovery_sent');
    }

    public function edit(): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('Auth/ResetPassword');
    }

    public function update(ResetPasswordRequest $request, AccountLinks $links): RedirectResponse
    {
        $data = $request->validated();
        if (! $links->consumeReset($data['email'], $data['token'], $data['password'])) {
            return redirect()->route('password.reset')->withErrors(['token' => 'authui.invalid_link']);
        }
        Inertia::clearHistory();

        return redirect()->route('login')->with('status', 'authui.password_updated');
    }
}
