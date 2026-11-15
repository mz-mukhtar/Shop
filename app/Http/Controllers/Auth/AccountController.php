<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\OtpPurpose;
use App\Services\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        Inertia::encryptHistory();

        return Inertia::render('Auth/Account', ['accessStatus' => $request->user()->tenant?->status ?? 'unassigned']);
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('account.show');
        }
        Inertia::encryptHistory();

        return Inertia::render('Auth/VerifyEmail');
    }

    public function send(Request $request, OtpService $otp): RedirectResponse
    {
        $otp->generate($request->user()->email, OtpPurpose::VerifyEmail, $request->user());

        return redirect()->route('verification.notice')->with('status', 'authui.verification_sent');
    }

    public function verify(Request $request, OtpService $otp): RedirectResponse
    {
        $validator = Validator::make($request->only('code'), ['code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']], ['code.*' => 'authui.invalid_code']);
        if ($validator->fails()) {
            return redirect()->route('verification.notice')->withErrors($validator);
        }
        if (! $otp->verify($request->user()->email, $validator->validated()['code'], OtpPurpose::VerifyEmail, $request->user())) {
            return redirect()->route('verification.notice')->withErrors(['code' => 'authui.invalid_code']);
        }

        return redirect()->route('account.show')->with('status', 'authui.verified');
    }
}
