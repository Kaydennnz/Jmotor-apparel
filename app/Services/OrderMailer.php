<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OrderMailer
{
    public static function sendOrderUpdate(Order $order, string $headline, ?string $note = null): void
    {
        $order->loadMissing('user');
        $email = $order->user?->email;
        if (! $email) {
            return;
        }

        if (config('mail.default') === 'log') {
            return;
        }

        $statusLabel = match ($order->status) {
            'out_for_delivery' => 'Out for Delivery (expected today)',
            default => ucfirst(str_replace('_', ' ', $order->status)),
        };

        $lines = [
            "Hello {$order->user->display_name},",
            '',
            $headline,
            '',
            "Order #: {$order->id}",
            "Status: {$statusLabel}",
            'Total: PHP '.number_format((float) $order->total_amount, 2),
        ];

        if ($note) {
            $lines[] = "Note: {$note}";
        }

        $lines[] = '';
        $lines[] = 'View your order details anytime in My Orders at '.url('/orders').'.';
        $lines[] = '';
        $lines[] = 'Thank you for riding with Jmotor Apparel!';

        try {
            Mail::raw(implode("\n", $lines), function ($message) use ($email, $order, $headline) {
                $message->to($email, $order->user->display_name)
                    ->subject("Jmotor Apparel — Order #{$order->id}: {$headline}");
            });
        } catch (\Throwable $e) {
            Log::warning('Order email notification failed.', [
                'order_id' => $order->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
