<?php

namespace App\Http\Controllers;

use App\Services\RestrictedChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SupportChatbotController extends Controller
{
    public function __invoke(Request $request, RestrictedChatbotService $chatbot): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        try {
            return response()->json($chatbot->answer(trim($validated['message'])))->header('Cache-Control', 'no-store');
        } catch (\RuntimeException $exception) {
            Log::notice('Support Buddy returned an unavailable response.');

            return response()->json([
                'message' => 'Support Buddy is unavailable right now. Please try again later.',
                'sources' => [],
            ], 503)->header('Cache-Control', 'no-store');
        }
    }
}
