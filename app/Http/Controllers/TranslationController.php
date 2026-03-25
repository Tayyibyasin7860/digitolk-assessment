<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTranslationRequest;
use App\Http\Requests\UpdateTranslationRequest;
use App\Models\Translation;
use App\Services\TranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TranslationController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private TranslationService $service)
    {
    }

    /**
     * Display a listing of translations.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $this->service->index(
            $request->only(['locale', 'key', 'content', 'tag'])
        );

        return response()->json($data);
    }

    /**
     * Store a newly created translation.
     */
    public function store(StoreTranslationRequest $request): JsonResponse
    {
        $translation = $this->service->store(
            $request->validated(),
            $request->input('tags', [])
        );

        return response()->json($translation, 201);
    }

    /**
     * Display the specified translation.
     */
    public function show(Translation $translation): JsonResponse
    {
        $data = $this->service->show($translation->id);

        return response()->json($data);
    }

    /**
     * Update the specified translation.
     */
    public function update(UpdateTranslationRequest $request, Translation $translation): JsonResponse
    {
        $updated = $this->service->update(
            $translation,
            $request->validated(),
            $request->input('tags', [])
        );

        return response()->json($updated);
    }

    /**
     * Delete the specified translation.
     */
    public function destroy(Translation $translation): JsonResponse
    {
        $this->service->destroy($translation);

        return response()->json(status: 204);
    }
}
