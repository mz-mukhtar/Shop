<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\AccountLinks;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function show(): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('Auth/Invitation');
    }

    public function store(ResetPasswordRequest $request, AccountLinks $links): RedirectResponse
    {
        $data = $request->validated();
        if (! $links->consumeInvitation($data['email'], $data['token'], $data['password'])) {
            return redirect()->route('invitation.show')->withErrors(['token' => 'authui.invalid_link']);
        }
        Inertia::clearHistory();

        return redirect()->route('login')->with('status', 'adminui.invitation_accepted');
    }
}
