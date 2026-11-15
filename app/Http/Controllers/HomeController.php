<?php

namespace App\Http\Controllers;

use App\Services\PublicDirectoryQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Public live-inventory showcase — no cart, no delivery.
     */
    public function index(Request $request, PublicDirectoryQuery $directory): Response
    {
        $request->validate(['page' => ['nullable', 'integer', 'between:1,10000']]);

        return Inertia::render('Welcome', $directory->home());
    }

    /**
     * Store any authenticated OTP audit / dev-log flag if needed.
     */
    public function ping(Request $request): JsonResponse
    {
        return response()->json(['pong' => true]);
    }
}
