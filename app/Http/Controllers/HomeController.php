<?php

namespace App\Http\Controllers;

use App\Services\PublicDirectoryQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class HomeController extends Controller
{
    /**
     * Public live-inventory showcase — no cart, no delivery.
     */
    public function index(Request $request, PublicDirectoryQuery $directory): Response
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'between:1,10000']]);

        return Inertia::render('Welcome', $directory->home(trim($request->string('q')), trim($request->string('category'))));
    }

    public function profile(Request $request, PublicDirectoryQuery $directory, int $shop, ?int $item = null): Response|HttpResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'between:1,10000']]);
        $data = $directory->profile($shop, $item, trim($request->string('q')));
        if ($data === null) {
            return Inertia::render('Directory/Unavailable')->toResponse($request)->setStatusCode(404);
        }

        return Inertia::render('Directory/Catalog', $data);
    }
}
