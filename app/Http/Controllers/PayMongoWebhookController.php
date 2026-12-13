<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Services\OrderMailer;
use App\Services\PayMongoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayMongoWebhookController extends Controller
{
    public function handle(Request $request, PayMongoService $payMongo): JsonResponse
    {
        $rawBody = $request->getContent();
        if (! $payMongo->verifyWebhookSignature($rawBody, $request->header('Paymongo-Signature'))) {
            return response()->json(['message' => 'Invalid webhook signature.'], 403);
        }

        $eventType = (string) $request->input('data.attributes.type', '');
        if (! in_array($eventType, ['checkout_session.payment.paid', 'payment.paid'], true)) {
            return response()->json(['status' => 'ignored']);
        }

        $resource = $request->input('data.attributes.data', []);
        $attributes = is_array($resource['attributes'] ?? null) ? $resource['attributes'] : [];
        $sessionId = (string) ($resource['id'] ?? '');
        $orderId = $attributes['metadata']['order_id'] ?? null;

        $order = null;
        if ($orderId) {
            $order = Order::query()->with('latestPayment')->find((int) $orderId);
        }

        if (! $order && $sessionId !== '') {
            $payment = Payment::query()->where('reference_number', $sessionId)->first();
            if ($payment) {
                $order = Order::query()->with('latestPayment')->find($payment->order_id);
            }
        }

        if (! $order || ! $order->latestPayment) {
            return response()->json(['status' => 'order_not_found'], 404);
        }

        if ($order->latestPayment->status === 'paid') {
            return response()->json(['status' => 'already_paid']);
        }

        DB::transaction(function () use ($order): void {
            $order->latestPayment->update([
                'status' => 'paid',
            ]);

            OrderStatusLog::query()->create([
                'order_id' => $order->id,
                'changed_by' => $order->user_id,
                'old_status' => $order->status,
                'new_status' => $order->status,
                'reason' => 'Automated GCash payment confirmed via PayMongo',
                'created_at' => now(),
            ]);
        });

        OrderMailer::sendOrderUpdate($order->fresh(), 'GCash payment confirmed');

        return response()->json(['status' => 'ok']);
    }
}
