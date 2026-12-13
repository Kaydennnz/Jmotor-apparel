<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Packing Slip — Order #{{ $order->id }} | {{ $settings->shop_name }}</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <style>
        .slip-wrap { max-width: 720px; margin: 32px auto; background: #fff; border: 1px solid #d5dad6; border-radius: 10px; padding: 28px; }
        .slip-head { display: flex; justify-content: space-between; gap: 16px; border-bottom: 1px solid #e0e4e0; padding-bottom: 16px; margin-bottom: 18px; }
        .slip-actions { display: flex; gap: 10px; margin-bottom: 16px; }
        @media print {
            .slip-actions { display: none; }
            .slip-wrap { border: 0; margin: 0; padding: 0; }
        }
    </style>
</head>
<body style="background: #f6f7f5; padding: 0 16px;">
    <div class="slip-wrap">
        <div class="slip-actions">
            <button type="button" class="add-button admin-small-button" onclick="window.print()">Print Packing Slip</button>
            <a href="{{ url()->previous() }}" class="secondary-button admin-small-button" style="text-decoration: none;">Back</a>
        </div>

        <div class="slip-head">
            <div>
                <h1 style="margin: 0; font-size: 1.4rem;">{{ $settings->shop_name }}</h1>
                <p style="margin: 4px 0 0; color: #56635b; font-size: 0.9rem;">{{ $settings->address }} · {{ $settings->contact_phone }}</p>
            </div>
            <div style="text-align: right;">
                <strong>Packing Slip</strong><br>
                <span>Order #{{ $order->id }}</span><br>
                <span style="font-size: 0.85rem; color: #56635b;">{{ $order->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</span>
            </div>
        </div>

        <p style="margin: 0 0 16px; line-height: 1.5;">
            <strong>Ship to:</strong> {{ $order->recipient_name }} ({{ $order->recipient_phone }})<br>
            {{ $order->shipping_address }}<br>
            @if ($order->delivery_note)
                <strong>Delivery note:</strong> <span style="white-space: pre-line;">{{ $order->delivery_note }}</span><br>
            @endif
            <strong>Status:</strong> {{ ucfirst($order->status) }}
            @if ($order->payments->first())
                · <strong>Payment:</strong> {{ strtoupper($order->payments->first()->method) }} ({{ $order->payments->first()->status }})
            @endif
        </p>

        <table class="panel-table">
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Variant</th>
                    <th>Qty</th>
                    <th>Unit Price</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>{{ $item->variant?->product?->name ?? 'Product' }}</td>
                        <td>{{ $item->variant?->size ?: 'Default' }} / {{ $item->variant?->color ?: 'Default' }}</td>
                        <td>{{ $item->quantity }}</td>
                        <td>₱{{ number_format((float) $item->unit_price, 2) }}</td>
                        <td>₱{{ number_format((float) $item->unit_price * $item->quantity, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p style="text-align: right; font-size: 1.15rem; font-weight: 700; margin-top: 16px;">
            Total: ₱{{ number_format((float) $order->total_amount, 2) }}
        </p>
    </div>
</body>
</html>
