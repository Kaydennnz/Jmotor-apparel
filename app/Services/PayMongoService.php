<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayMongoService
{
    private const API_BASE = 'https://api.paymongo.com/v1';

    public function isEnabled(): bool
    {
        return (bool) config('jmotor.paymongo.enabled', false)
            && trim((string) config('jmotor.paymongo.secret_key', '')) !== '';
    }

    /**
     * Create a PayMongo Checkout Session for GCash and return ['id' => ..., 'checkout_url' => ...] or null.
     */
    public function createGcashCheckoutSession(Order $order, string $successUrl, string $cancelUrl): ?array
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $secretKey = trim((string) config('jmotor.paymongo.secret_key', ''));
        $amountCentavos = max(100, (int) round(((float) $order->total_amount) * 100));

        try {
            $response = Http::withBasicAuth($secretKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post(self::API_BASE.'/checkout_sessions', [
                    'data' => [
                        'attributes' => [
                            'billing' => [
                                'name' => $order->recipient_name,
                                'phone' => $order->recipient_phone,
                            ],
                            'description' => 'Jmotor Apparel Order '.$order->order_number,
                            'line_items' => [
                                [
                                    'currency' => 'PHP',
                                    'amount' => $amountCentavos,
                                    'name' => 'Jmotor Apparel Order '.$order->order_number,
                                    'quantity' => 1,
                                ],
                            ],
                            'payment_method_types' => ['gcash'],
                            'reference_number' => $order->order_number,
                            'success_url' => $successUrl,
                            'cancel_url' => $cancelUrl,
                            'metadata' => [
                                'order_id' => (string) $order->id,
                                'order_number' => $order->order_number,
                            ],
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('PayMongo checkout session creation failed.', [
                    'order_id' => $order->id,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            $data = $response->json('data');
            $sessionId = $data['id'] ?? null;
            $checkoutUrl = $data['attributes']['checkout_url'] ?? null;

            if (! $sessionId || ! $checkoutUrl) {
                return null;
            }

            return [
                'id' => (string) $sessionId,
                'checkout_url' => (string) $checkoutUrl,
            ];
        } catch (\Throwable $e) {
            Log::warning('PayMongo API request failed.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Verify PayMongo webhook signature header: t=<timestamp>,te=<test_sig>,li=<live_sig>.
     */
    public function verifyWebhookSignature(string $payload, ?string $signatureHeader): bool
    {
        $webhookSecret = trim((string) config('jmotor.paymongo.webhook_secret', ''));
        if ($webhookSecret === '') {
            return true;
        }

        if (! $signatureHeader) {
            return false;
        }

        $parts = [];
        foreach (explode(',', $signatureHeader) as $segment) {
            $pair = explode('=', trim($segment), 2);
            if (count($pair) === 2) {
                $parts[$pair[0]] = $pair[1];
            }
        }

        $timestamp = $parts['t'] ?? null;
        if (! $timestamp) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $webhookSecret);
        $candidate = ($parts['li'] ?? '') !== '' ? $parts['li'] : ($parts['te'] ?? '');

        return $candidate !== '' && hash_equals($expected, $candidate);
    }
}
