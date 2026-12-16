<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class SafepayPaymentGateway
{
    public function isConfigured(): bool
    {
        return filled(config('services.safepay.secret_key'))
            && filled(config('services.safepay.api_key'))
            && filled(config('services.safepay.webhook_secret'));
    }

    public function assertReadyFor(string $currency): void
    {
        if (! in_array(strtoupper($currency), ['PKR', 'USD'], true)) {
            throw new RuntimeException('Safepay checkout is configured for PKR or USD only.');
        }
        if (! $this->isConfigured()) {
            throw new RuntimeException('Safepay sandbox credentials are not configured yet.');
        }
        if (config('services.safepay.environment') === 'production' && ! config('services.safepay.production_enabled')) {
            throw new RuntimeException('Production payments are disabled until the application owner explicitly enables them.');
        }
    }

    /** @return array{reference: string, checkout_url: string} */
    public function createHostedCheckout(int $amountMinor, string $currency, string $orderReference, string $returnUrl, string $cancelUrl, ?callable $trackerCreated = null): array
    {
        $this->assertReadyFor($currency);
        if ($amountMinor < 1) {
            throw new RuntimeException('Safepay requires a positive amount.');
        }

        $base = rtrim(config('services.safepay.api_host'), '/');
        $headers = ['X-SFPY-MERCHANT-SECRET' => config('services.safepay.secret_key')];
        $session = Http::acceptJson()->asJson()->withHeaders($headers)->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(12)->post($base.'/order/payments/v3/', [
            'merchant_api_key' => config('services.safepay.api_key'),
            'intent' => config('services.safepay.intent', 'CYBERSOURCE'),
            'mode' => 'payment',
            'entry_mode' => 'raw',
            'currency' => strtoupper($currency),
            'amount' => $amountMinor,
            'metadata' => ['source' => 'hosted', 'order_id' => $orderReference],
            'include_fees' => false,
        ]);
        if (! $session->successful() || ! is_string($session->json('data.tracker.token'))) {
            $this->logProviderFailure('create_payment_tracker', $session);
            throw new RuntimeException('Safepay did not create a valid payment tracker. Check sandbox configuration and currency.');
        }
        $tracker = $session->json('data.tracker.token');
        if ($trackerCreated) $trackerCreated($tracker);

        $auth = Http::acceptJson()->asJson()->withHeaders($headers)->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(12)->post($base.'/client/passport/v1/token', []);
        if (! $auth->successful() || ! is_string($auth->json('data'))) {
            $this->logProviderFailure('create_checkout_auth_token', $auth);
            throw new RuntimeException('Safepay did not return a checkout authentication token.');
        }

        return [
            'reference' => $tracker,
            'checkout_url' => $this->checkoutUrl($tracker, $auth->json('data'), $returnUrl, $cancelUrl),
        ];
    }

    public function refreshHostedCheckout(string $tracker, string $currency, string $returnUrl, string $cancelUrl): string
    {
        $this->assertReadyFor($currency);
        if (! preg_match('/^track_[A-Za-z0-9-]+$/', $tracker)) {
            throw new RuntimeException('Safepay payment reference is not valid for checkout.');
        }

        $base = rtrim(config('services.safepay.api_host'), '/');
        $auth = Http::acceptJson()->asJson()
            ->withHeaders(['X-SFPY-MERCHANT-SECRET' => config('services.safepay.secret_key')])
            ->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(12)->post($base.'/client/passport/v1/token', []);

        if (! $auth->successful() || ! is_string($auth->json('data'))) {
            $this->logProviderFailure('refresh_checkout_auth_token', $auth);
            throw new RuntimeException('Safepay did not return a checkout authentication token.');
        }

        return $this->checkoutUrl($tracker, $auth->json('data'), $returnUrl, $cancelUrl);
    }

    private function checkoutUrl(string $tracker, string $authToken, string $returnUrl, string $cancelUrl): string
    {
        // The tracker + time-based token flow is Safepay's embedded checkout
        // protocol. `/checkout/pay` is a different/legacy flow and rejects the
        // session even when its `env` parameter is present.
        return rtrim(config('services.safepay.checkout_host'), '/').'/embedded?'.http_build_query([
            'tracker' => $tracker,
            'tbt' => $authToken,
            'environment' => config('services.safepay.environment', 'sandbox'),
            'source' => 'hosted',
            'redirect_url' => $returnUrl,
            'cancel_url' => $cancelUrl,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Asks Safepay to refund part or all of a captured payment (Safepay "Refund API").
     * Safepay answers with the tracker state TRACKER_REFUNDED (full) or TRACKER_PARTIAL_REFUND (partial).
     * The money movement itself is recorded only from the signed payment.refunded webhook.
     *
     * @return array{outcome: 'accepted'|'rejected'|'unknown', state: ?string, error_codes: list<string>, http_status: ?int}
     */
    public function refund(string $tracker, int $amountMinor, string $currency): array
    {
        $this->assertReadyFor($currency);
        if (! preg_match('/^track_[A-Za-z0-9-]+$/', $tracker)) {
            throw new RuntimeException('Safepay payment reference is not valid for a refund.');
        }
        if ($amountMinor < 1) {
            throw new RuntimeException('A refund needs a positive amount.');
        }

        $base = rtrim(config('services.safepay.api_host'), '/');
        $secret = ['X-SFPY-MERCHANT-SECRET' => config('services.safepay.secret_key')];
        try {
            // Safepay's refund guide authenticates with a time-based token (TBT) created from the secret key.
            $auth = Http::acceptJson()->asJson()->withHeaders($secret)->withOptions(['allow_redirects' => false])
                ->connectTimeout(5)->timeout(12)->post($base.'/client/passport/v1/token', []);
            if (! $auth->successful() || ! is_string($auth->json('data'))) {
                $this->logProviderFailure('refund_auth_token', $auth);
                // No refund request was sent, so the admin can safely try again.
                return ['outcome' => 'rejected', 'state' => null, 'error_codes' => ['auth_token_unavailable'], 'http_status' => $auth->status()];
            }

            $path = str_replace('{tracker}', rawurlencode($tracker), (string) config('services.safepay.refund_path'));
            $response = Http::acceptJson()->asJson()->withHeaders($secret)->withToken($auth->json('data'))
                ->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(20)
                ->post($base.'/'.ltrim($path, '/'), ['amount' => $amountMinor, 'currency' => strtoupper($currency)]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            // Safepay may or may not have received the request. Its guide says to check the payment before retrying.
            return ['outcome' => 'unknown', 'state' => null, 'error_codes' => ['connection_error'], 'http_status' => null];
        }

        $state = $response->json('data.tracker.state');
        $state = is_string($state) ? Str::limit(preg_replace('/[^A-Z0-9_]/', '', strtoupper($state)) ?? '', 60, '') : null;
        if ($response->successful() && in_array($state, ['TRACKER_REFUNDED', 'TRACKER_PARTIAL_REFUND'], true)) {
            return ['outcome' => 'accepted', 'state' => $state, 'error_codes' => [], 'http_status' => $response->status()];
        }

        $this->logProviderFailure('refund', $response);
        $codes = collect((array) $response->json('status.errors', []))
            ->map(fn ($error) => is_string($error) ? $error : (is_array($error) ? ($error['code'] ?? $error['type'] ?? null) : null))
            ->filter(fn ($code) => is_string($code))
            ->map(fn (string $code) => Str::limit(preg_replace('/[^A-Za-z0-9_. -]/', '', $code) ?? '', 80, ''))
            ->filter()->unique()->take(5)->values()->all();
        // A clear 4xx means Safepay refused the request and moved no money. Anything else is uncertain.
        $outcome = $response->clientError() ? 'rejected' : 'unknown';

        return ['outcome' => $outcome, 'state' => $state ?: null, 'error_codes' => $codes, 'http_status' => $response->status()];
    }

    public function verifiesWebhook(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('services.safepay.webhook_secret');
        if ($secret === '' || ! is_string($signature) || ! preg_match('/^[a-fA-F0-9]{128}$/', $signature)) {
            return false;
        }
        return hash_equals(hash_hmac('sha512', $rawBody, $secret), strtolower($signature));
    }

    private function logProviderFailure(string $stage, \Illuminate\Http\Client\Response $response): void
    {
        $errors = $response->json('status.errors', []);
        $errorCodes = collect(is_array($errors) ? $errors : [])
            ->map(function ($error): ?string {
                if (is_string($error)) {
                    return preg_match('/^[A-Z0-9_.-]{1,60}$/i', $error) ? $error : 'provider_error';
                }
                if (is_array($error)) {
                    foreach (['code', 'type'] as $key) {
                        if (isset($error[$key]) && is_string($error[$key])) {
                            return Str::limit(preg_replace('/[^A-Z0-9_.-]/i', '', $error[$key]) ?? '', 60, '');
                        }
                    }
                }
                return null;
            })
            ->filter()
            ->unique()
            ->take(5)
            ->values()
            ->all();

        Log::warning('Safepay checkout API request failed.', [
            'stage' => $stage,
            'http_status' => $response->status(),
            'provider_error_codes' => $errorCodes,
            'tracker_token_returned' => is_string($response->json('data.tracker.token')),
            'auth_token_returned' => is_string($response->json('data')),
        ]);
    }
}
