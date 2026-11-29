<?php

namespace App\Http\Controllers;

use App\OtpPurpose;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OtpController extends Controller
{
    public function __construct(private readonly OtpService $otpService) {}

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate(['target' => ['required', 'string'], 'purpose' => ['required', 'in:verify_email']]);

        return response()->json($this->otpService->generate($data['target'], OtpPurpose::from($data['purpose'])), 202);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target' => ['required', 'string'], 'purpose' => ['required', 'in:verify_email'],
            'code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ]);
        $verified = $this->otpService->verify($data['target'], $data['code'], OtpPurpose::from($data['purpose']));

        return response()->json([
            'ok' => $verified,
            'message' => $verified ? 'Email verified.' : 'The verification code is invalid or unavailable.',
        ], $verified ? 200 : 422);
    }
}
