<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\OtpPurpose;
use App\Services\OtpService;
use App\Support\PlanEligibility;
use App\Support\TenantContext;
use App\Support\WorkspaceLanding;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function show(Request $request, PlanEligibility $plans, TenantContext $context): Response
    {
        Inertia::encryptHistory();

        $tenant = $request->user()->tenant;
        $status = match (true) {
            ! $tenant => 'unassigned',
            $tenant->status !== 'active' => $tenant->status,
            ! $plans->valid($tenant, true) => 'plan_blocked',
            $plans->expired($tenant) => 'expired',
            default => 'active',
        };

        $actor = $request->user();
        $role = UserRole::tryFrom((string) $actor->role);
        $canOpen = in_array($status, ['active', 'expired'], true) && $role && $role !== UserRole::SuperAdmin
            && $context->runForUser($actor, fn (): bool => Gate::allows('shop.view'));

        return Inertia::render('Auth/Account', [
            'accessStatus' => $status,
            'role' => $actor->role,
            'shopUrl' => $canOpen ? route('shop.home') : null,
        ]);
    }

    public function verification(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return app(WorkspaceLanding::class)->redirect($request);
        }
        Inertia::encryptHistory();

        return Inertia::render('Auth/VerifyEmail');
    }

    public function send(Request $request, OtpService $otp): RedirectResponse
    {
        if (! $otp->sendToAccount($request->user())) {
            return redirect()->route('verification.notice')->withErrors(['code' => 'authui.delivery_failed']);
        }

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

        $request->user()->refresh();

        return app(WorkspaceLanding::class)->redirect($request)->with('status', 'authui.verified');
    }
}
