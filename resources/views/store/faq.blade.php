@extends('layouts.store')

@section('title', 'FAQ | Jmotor Apparel')

@section('content')
<main class="order-page">
    <div class="order-page-heading">
        <p class="eyebrow">Help &amp; Information</p>
        <h1>Frequently Asked Questions</h1>
    </div>

    <div class="faq-list">
        <section class="checkout-section">
            <h2>What payment methods do you accept?</h2>
            <p>
                Depending on store availability, you can pay via <strong>Cash on Delivery (COD)</strong>,
                <strong>GCash</strong> (send to {{ $settings->gcash_name }} at {{ $settings->gcash_number }} and submit your reference number),
                or <strong>Card</strong>.
            </p>
        </section>

        <section class="checkout-section">
            <h2>How do I track or cancel my order?</h2>
            <p>
                Open <strong>My orders</strong> in the top navigation bar to view live status updates
                (<code>pending → confirmed → shipped → out for delivery → delivered</code>). You can cancel an order while it is still
                <strong>pending</strong> or <strong>confirmed</strong>; stock is automatically restored and paid orders are queued for refund.
            </p>
        </section>

        <section class="checkout-section">
            <h2>How do I register an account?</h2>
            <p>
                Click <strong>Register</strong> and choose either a Philippine mobile number (<code>+63 9XXXXXXXXX</code>)
                or an <strong>Email address</strong>. Enter the 6-digit verification code to verify your contact and set your full name and password.
            </p>
        </section>

        <section class="checkout-section">
            <h2>How can I contact the shop?</h2>
            <p>
                Reach <strong>{{ $settings->shop_name }}</strong> at <strong>{{ $settings->contact_phone }}</strong>
                or visit us at <strong>{{ $settings->address }}</strong>.
            </p>
        </section>
    </div>
</main>
@endsection
