<?php

namespace App\Http\Controllers;

use App\Services\RestrictedChatbotService;
use App\Services\ChatbotUsageService;
use App\Services\ChatbotLimitException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SupportChatbotController extends Controller
{
    public function __invoke(Request $request, RestrictedChatbotService $chatbot, ChatbotUsageService $usage): JsonResponse
    {
        try {
            $usage->consumeMessage($request);
            $validated = $request->validate([
                'message' => ['required', 'string', 'max:'.config('chatbot.max_message_length', 500)],
                'history' => ['prohibited'], 'user_id' => ['prohibited'], 'role' => ['prohibited'],
            ]);
            return response()->json($chatbot->answer(trim($validated['message'])))->header('Cache-Control', 'no-store');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            throw $exception;
        } catch (ChatbotLimitException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'sources' => [], 'retry_after' => $exception->retryAfter], 429)
                ->header('Retry-After', (string) $exception->retryAfter)->header('Cache-Control', 'no-store');
        } catch (\Throwable $exception) {
            Log::notice('Support Buddy returned an unavailable response.');

            return response()->json([
                'message' => 'Support Buddy is unavailable right now. Please try again later.',
                'sources' => [],
            ], 503)->header('Cache-Control', 'no-store');
        }
    }
}
