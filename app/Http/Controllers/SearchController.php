<?php

namespace App\Http\Controllers;

use App\Support\GlobalSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request, GlobalSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json($search->search($request->user(), (string) ($data['q'] ?? '')))
            ->header('Cache-Control', 'no-store');
    }
}
