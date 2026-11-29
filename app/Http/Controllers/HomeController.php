<?php

namespace App\Http\Controllers;

use App\Services\PublicDirectoryQuery;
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
}
