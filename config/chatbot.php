<?php

return [
    // Use a shared persistent store on every application node in a multi-node deployment.
    'cache_store' => env('CHATBOT_CACHE_STORE', env('CACHE_STORE', 'file')),
    'message_limit' => max(1, (int) env('CHATBOT_MESSAGE_LIMIT', 100)),
    'window_seconds' => max(1, (int) env('CHATBOT_WINDOW_SECONDS', 86400)),
    'burst_limit' => max(1, (int) env('CHATBOT_BURST_LIMIT', 30)),
    'burst_seconds' => max(1, (int) env('CHATBOT_BURST_SECONDS', 60)),
    'api_limit' => max(1, (int) env('CHATBOT_API_LIMIT', 100)),
    'api_window_seconds' => max(1, (int) env('CHATBOT_API_WINDOW_SECONDS', 3600)),
    'answer_cache_seconds' => max(1, (int) env('CHATBOT_ANSWER_CACHE_SECONDS', 300)),
    'failure_cooldown_seconds' => max(1, (int) env('CHATBOT_FAILURE_COOLDOWN_SECONDS', 60)),
    'max_message_length' => 500,
];
