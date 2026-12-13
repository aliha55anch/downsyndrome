<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ChatbotUsageService
{
    public function cache(): \Illuminate\Contracts\Cache\Repository
    {
        $store = (string) config('chatbot.cache_store', 'file');
        if (! app()->environment('testing') && config("cache.stores.$store.driver") === 'array') {
            throw new \RuntimeException('A persistent chatbot cache is required.');
        }
        return Cache::store($store);
    }

    public function consumeMessage(Request $request): void
    {
        $ip = $request->ip() ?? 'unknown';
        $packed = @inet_pton($ip);
        // Rotating IPv6 privacy addresses in one /64 do not reset the network budget.
        if ($packed !== false && strlen($packed) === 16) $ip = bin2hex(substr($packed, 0, 8));
        $identities = ['ip:'.hash('sha256', $ip)];
        if ($request->user()) $identities[] = 'user:'.$request->user()->getAuthIdentifier();
        $budgets = [];
        foreach ($identities as $identity) {
            $budgets[] = [$identity.':burst', (int) config('chatbot.burst_limit'), (int) config('chatbot.burst_seconds')];
            $budgets[] = [$identity.':messages', (int) config('chatbot.message_limit'), (int) config('chatbot.window_seconds')];
        }
        $this->consume($budgets);
    }

    public function consumeApiCall(): void
    {
        $this->consume([['api:global', (int) config('chatbot.api_limit'), (int) config('chatbot.api_window_seconds')]]);
    }

    private function consume(array $budgets): void
    {
        $cache = $this->cache();
        // Read/check/increment every applicable budget as one atomic operation.
        $cache->lock('chatbot:quota-lock', 5)->block(2, function () use ($cache, $budgets): void {
            $now = now()->timestamp;
            $records = [];
            $retryAfter = 0;
            foreach ($budgets as [$identity, $limit, $seconds]) {
                $key = 'chatbot:quota:'.$identity;
                $record = $cache->get($key);
                if (! is_array($record) || $record['expires'] <= $now) $record = ['count' => 0, 'expires' => $now + max(1, $seconds)];
                if ($record['count'] >= max(1, $limit)) $retryAfter = max($retryAfter, $record['expires'] - $now);
                $records[$key] = $record;
            }
            if ($retryAfter > 0) throw new ChatbotLimitException($retryAfter);
            foreach ($records as $key => $record) {
                $record['count']++;
                $cache->put($key, $record, max(1, $record['expires'] - $now));
            }
        });
    }
}
