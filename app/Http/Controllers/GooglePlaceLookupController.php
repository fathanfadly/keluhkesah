<?php

namespace App\Http\Controllers;

use App\Services\GooglePlaceResolverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class GooglePlaceLookupController extends Controller
{
    public function resolve(Request $request, GooglePlaceResolverService $resolver): JsonResponse
    {
        $validated = $request->validate([
            'input' => ['required', 'string', 'max:1000'],
        ], [
            'input.required' => 'Masukkan link Google Maps atau nama usaha terlebih dahulu.',
        ]);

        try {
            $result = $resolver->resolve($validated['input']);

            return response()->json([
                'ok' => true,
                ...$result,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
