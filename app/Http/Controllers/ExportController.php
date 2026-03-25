<?php

namespace App\Http\Controllers;

use App\Services\TranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private TranslationService $service)
    {
    }

    /**
     * Export translations by locale.
     */
    public function export(Request $request): JsonResponse
    {
        $request->validate([
            'locale' => ['required', 'string'],
        ]);

        $grouped = $request->boolean('grouped', false);
        $data = $this->service->export($request->input('locale'), $grouped);

        $etagKey = $request->input('locale') . ($grouped ? '_grouped' : '');

        return response()
            ->json($data)
            ->header('Cache-Control', 'no-cache, must-revalidate')
            ->header('ETag', md5($etagKey));
    }
}
