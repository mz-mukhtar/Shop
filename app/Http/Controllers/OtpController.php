<?php

namespace App\Http\Controllers;

use App\Models\OtpCode;
use App\Models\User;
use App\OtpPurpose;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OtpController extends Controller
{
    public function __construct(private readonly OtpService $otpService) {}

    /**
     * Generate and dispatch a 6-digit OTP for the given purpose.
     */
    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target' => ['required', 'string', 'max:255'],
            'purpose' => ['required', 'string', 'in:verify_email,reset_password,recover_email'],
        ]);

        $purpose = OtpPurpose::from($validated['purpose']);
        $target = trim($validated['target']);

        $user = $this->resolveUser($target);

        $result = $this->otpService->generate($target, $purpose, $user);

        return response()->json([
            'ok' => true,
            'message' => 'OTP sent to '.$result['masked_target'].'.',
            ...$result,
        ]);
    }

    /**
     * Verify a submitted 6-digit code against the latest pending code.
     */
    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
            'purpose' => ['required', 'string', 'in:verify_email,reset_password,recover_email'],
        ]);

        $target = trim($validated['target']);
        $purpose = OtpPurpose::from($validated['purpose']);

        $otpCode = OtpCode::query()
            ->where('target_email_or_phone', $target)
            ->where('purpose', $purpose->value)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if ($otpCode === null) {
            return response()->json([
                'ok' => false,
                'reason' => 'no_code',
                'message' => 'No pending code found. Request a new one.',
            ], 404);
        }

        $result = $this->otpService->verify($otpCode, $validated['code']);

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                ...$result,
                'message' => $this->messageFor($result['reason']),
            ], 422);
        }

        $user = $otpCode->user_id !== null ? User::find($otpCode->user_id) : null;

        if ($user !== null && $purpose === OtpPurpose::VerifyEmail) {
            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
                'is_otp_verified' => true,
            ])->save();
        }

        return response()->json([
            'ok' => true,
            'message' => 'Code verified successfully.',
            'reason' => null,
            'user_id' => $result['user_id'],
        ]);
    }

    private function resolveUser(string $target): ?User
    {
        return filter_var($target, FILTER_VALIDATE_EMAIL)
            ? User::query()->where('email', $target)->first()
            : User::query()->where('phone', $target)->first();
    }

    private function messageFor(string $reason): string
    {
        return match ($reason) {
            'expired' => 'This code has expired. Request a new one.',
            'already_used' => 'This code was already used. Request a new one.',
            'too_many_attempts' => 'Too many attempts. Request a new code.',
            'invalid_code' => 'That code is not correct. Check and try again.',
            default => 'Verification failed.',
        };
    }
}
