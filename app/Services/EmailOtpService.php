<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailOtpService
{
    public function sendOtp(string $email, string $code, string $subject): bool
    {
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return false;
        }

        try {
            return Mail::raw(
                "Your Jmotor Apparel verification code is: {$code}\n\nThis code expires in 5 minutes.",
                function ($message) use ($email, $subject) {
                    $message->to($email)->subject($subject);
                }
            ) !== null;
        } catch (Throwable $exception) {
            Log::warning('Verification email delivery failed.', [
                'email' => $email,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
