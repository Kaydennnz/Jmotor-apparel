<?php

namespace App\Services;

use App\Support\PhoneHelper;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    /**
     * Send an OTP SMS via the configured Android SMS Gateway.
     * Returns true when the gateway accepts the message, false otherwise.
     */
    public function sendOtp(string $phone, string $code): bool
    {
        if (config('jmotor.otp_mode') !== 'gateway') {
            return false;
        }

        $url = trim((string) config('jmotor.sms_gateway.url', ''));
        if ($url === '') {
            Log::warning('SMS gateway mode enabled, but SMS_GATEWAY_URL is not configured.');

            return false;
        }

        $recipient = $this->formatRecipient($phone);
        $message = "Your Jmotor Apparel verification code is: {$code}. It expires in 5 minutes.";

        try {
            $request = Http::timeout((int) config('jmotor.sms_gateway.timeout', 10))
                ->acceptJson();

            $apiKey = trim((string) config('jmotor.sms_gateway.api_key', ''));
            $token = trim((string) config('jmotor.sms_gateway.token', ''));
            $username = trim((string) config('jmotor.sms_gateway.username', ''));
            $password = (string) config('jmotor.sms_gateway.password', '');

            if ($apiKey !== '') {
                $request = $request->withHeaders(['X-API-Key' => $apiKey]);
            } elseif ($token !== '') {
                $request = $request->withToken($token);
            } elseif ($username !== '') {
                $request = $request->withBasicAuth($username, $password);
            }

            $payload = [
                'message' => $message,
                'phone' => $recipient,
                'phoneNumbers' => [$recipient],
                'to' => $recipient,
            ];

            $from = trim((string) config('jmotor.sms_gateway.from', ''));
            if ($from !== '') {
                $payload['from'] = $this->formatRecipient($from);
                $payload['channel'] = 'sms';
            }

            $response = $request->post($url, $payload);

            if ($response->successful()) {
                return true;
            }

            Log::warning('Android SMS Gateway returned a non-success response.', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::warning('Android SMS Gateway request failed.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function shouldStoreDemoCode(bool $sentReal): bool
    {
        if ($sentReal) {
            return false;
        }

        $mode = config('jmotor.otp_mode');
        if ($mode === 'demo') {
            return true;
        }

        return $mode === 'gateway' && (bool) config('jmotor.sms_gateway.fallback_to_demo', true);
    }

    private function formatRecipient(string $phone): string
    {
        $normalized = PhoneHelper::normalize($phone) ?? $phone;
        if (preg_match('/^0(9\d{9})$/', $normalized, $matches)) {
            return '+63'.$matches[1];
        }

        return $normalized;
    }
}
