<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_android_sms_gateway_sends_otp_when_enabled(): void
    {
        config()->set('jmotor.otp_mode', 'gateway');
        config()->set('jmotor.sms_gateway.url', 'http://192.168.1.50:8080/message');
        config()->set('jmotor.sms_gateway.token', 'secret-gateway-token');

        Http::fake([
            '192.168.1.50:8080/*' => Http::response(['status' => 'queued'], 200),
        ]);

        $response = $this->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09171234567',
        ]);

        $response->assertRedirect(route('register'));
        $response->assertSessionMissing('demo_otp_code');
        $response->assertSessionHas('status', 'Verification code sent to 09171234567.');

        Http::assertSent(function ($request) {
            return $request->url() === 'http://192.168.1.50:8080/message'
                && $request->hasHeader('Authorization', 'Bearer secret-gateway-token')
                && ($request['phone'] ?? null) === '+639171234567'
                && ($request['to'] ?? null) === '+639171234567'
                && str_contains((string) ($request['message'] ?? ''), 'Jmotor Apparel verification code');
        });
    }

    public function test_infinireach_sms_gateway_sends_x_api_key_and_from_channel(): void
    {
        config()->set('jmotor.otp_mode', 'gateway');
        config()->set('jmotor.sms_gateway.url', 'https://api.infinireach.io/api/v1/messages');
        config()->set('jmotor.sms_gateway.api_key', 'infini_test_key');
        config()->set('jmotor.sms_gateway.from', '09170001111');

        Http::fake([
            'api.infinireach.io/*' => Http::response(['status' => 'queued'], 200),
        ]);

        $response = $this->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09171234567',
        ]);

        $response->assertRedirect(route('register'));
        $response->assertSessionMissing('demo_otp_code');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.infinireach.io/api/v1/messages'
                && $request->hasHeader('X-API-Key', 'infini_test_key')
                && ($request['to'] ?? null) === '+639171234567'
                && ($request['from'] ?? null) === '+639170001111'
                && ($request['channel'] ?? null) === 'sms'
                && str_contains((string) ($request['message'] ?? ''), 'Jmotor Apparel verification code');
        });
    }

    public function test_android_sms_gateway_falls_back_to_demo_when_unreachable(): void
    {
        config()->set('jmotor.otp_mode', 'gateway');
        config()->set('jmotor.sms_gateway.url', 'http://192.168.1.50:8080/message');
        config()->set('jmotor.sms_gateway.fallback_to_demo', true);

        Http::preventStrayRequests();
        Http::fake([
            '192.168.1.50:8080/*' => Http::response(['error' => 'offline'], 500),
        ]);

        $response = $this->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09179998888',
        ]);

        $response->assertRedirect(route('register'));
        $response->assertSessionHas('demo_otp_code')
            ->assertSessionHas('status', 'SMS failed. A demo code is shown.');

        $retry = $this->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09179998888',
        ]);

        $retry->assertRedirect(route('register'))
            ->assertSessionHas('demo_otp_code')
            ->assertSessionHas('status', 'SMS failed. A demo code is shown.');
        Http::assertSentCount(2);
    }

    public function test_failed_sms_without_demo_code_shows_error_and_allows_retry(): void
    {
        config()->set('jmotor.otp_mode', 'gateway');
        config()->set('jmotor.sms_gateway.url', 'http://192.168.1.50:8080/message');
        config()->set('jmotor.sms_gateway.fallback_to_demo', false);

        Http::preventStrayRequests();
        Http::fake([
            '192.168.1.50:8080/*' => Http::response(['error' => 'offline'], 500),
        ]);

        $response = $this->from(route('register'))->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09179998887',
        ]);

        $response->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'phone' => 'SMS could not be sent. Please try again.',
            ])
            ->assertSessionMissing('demo_otp_code');

        $retry = $this->followingRedirects()->from(route('register'))->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09179998887',
        ]);

        $retry->assertOk()
            ->assertSee('SMS could not be sent. Please try again.');
        Http::assertSentCount(2);
    }

    public function test_successful_sms_cooldown_error_is_visible_on_registration_step_two(): void
    {
        config()->set('jmotor.otp_mode', 'gateway');
        config()->set('jmotor.sms_gateway.url', 'http://192.168.1.50:8080/message');

        Http::preventStrayRequests();
        Http::fake([
            '192.168.1.50:8080/*' => Http::response(['status' => 'queued'], 200),
        ]);

        $this->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09179998886',
        ])->assertRedirect(route('register'));

        $retry = $this->followingRedirects()->from(route('register'))->post('/register/request-code', [
            'method' => 'phone',
            'phone' => '09179998886',
        ]);

        $retry->assertOk()
            ->assertSee('Please wait 60 seconds before requesting another verification code.');
        Http::assertSentCount(1);
    }

    public function test_paymongo_gcash_checkout_redirects_and_signed_webhook_marks_paid(): void
    {
        config()->set('jmotor.paymongo.enabled', true);
        config()->set('jmotor.paymongo.secret_key', 'sk_test_dummy_key');
        config()->set('jmotor.paymongo.webhook_secret', 'whsec_test_secret');

        Http::fake([
            'api.paymongo.com/v1/checkout_sessions' => Http::response([
                'data' => [
                    'id' => 'cs_test_12345',
                    'attributes' => [
                        'checkout_url' => 'https://checkout.paymongo.com/cs_test_12345',
                    ],
                ],
            ], 200),
        ]);

        $customer = User::query()->create([
            'phone' => '09171234567',
            'display_name' => 'Juan Dela Cruz',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'password' => bcrypt('Password123!'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->where('is_active', true)->where('stock', '>', 0)->firstOrFail();

        $this->actingAs($customer)
            ->post('/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertRedirect();

        $checkoutResponse = $this->actingAs($customer)->post('/checkout', [
            'recipient_name' => 'Juan Dela Cruz',
            'recipient_phone' => '09171234567',
            'street_address' => '123 Rizal Ave',
            'barangay' => 'Tetuan',
            'city' => 'Zamboanga City',
            'province' => 'Zamboanga del Sur',
            'postal_code' => '7000',
            'payment_method' => 'gcash',
        ]);

        $checkoutResponse->assertRedirect('https://checkout.paymongo.com/cs_test_12345');

        $order = Order::query()->with('latestPayment')->latest('id')->firstOrFail();
        $this->assertSame('cs_test_12345', $order->latestPayment->reference_number);
        $this->assertSame('unpaid', $order->latestPayment->status);

        $payload = json_encode([
            'data' => [
                'attributes' => [
                    'type' => 'checkout_session.payment.paid',
                    'data' => [
                        'id' => 'cs_test_12345',
                        'attributes' => [
                            'metadata' => [
                                'order_id' => (string) $order->id,
                            ],
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        // Invalid signature must be rejected
        $this->postJson('/webhooks/paymongo', json_decode($payload, true), [
            'Paymongo-Signature' => 't=1700000000,te=invalid',
        ])->assertStatus(403);

        // Valid signed webhook marks payment as paid
        $timestamp = '1700000000';
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test_secret');

        $webhookResponse = $this->call(
            'POST',
            '/webhooks/paymongo',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_PAYMONGO_SIGNATURE' => "t={$timestamp},te={$signature}",
            ],
            $payload
        );

        $webhookResponse->assertOk()->assertJson(['status' => 'ok']);

        $order->refresh();
        $this->assertSame('paid', $order->latestPayment->status);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'reason' => 'Automated GCash payment confirmed via PayMongo',
        ]);
    }

    public function test_unauthenticated_panel_routes_redirect_to_panel_login(): void
    {
        $this->get('/staff')->assertRedirect(route('panel.login'));
        $this->get('/admin')->assertRedirect(route('panel.login'));
    }

    public function test_phone_sms_otp_password_reset_flow(): void
    {
        $customer = User::query()->create([
            'phone' => '09178887777',
            'display_name' => 'Phone Only Rider',
            'first_name' => 'Phone',
            'last_name' => 'Rider',
            'password_hash' => 'OldPass123!',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $this->post('/forgot-password/phone/request', [
            'phone' => '9178887777',
        ])->assertRedirect(route('password.request', ['method' => 'phone']));

        $code = session('demo_reset_otp_code');
        $this->assertNotEmpty($code);

        $this->post('/forgot-password/phone/reset', [
            'code' => $code,
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertRedirect(route('login'));

        $this->post('/login', [
            'phone' => '9178887777',
            'password' => 'NewPass123!',
        ])->assertRedirect(route('catalog'));
    }

    public function test_admin_can_delete_unused_category_only(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->post('/admin/categories', ['name' => 'Temp Gear'])
            ->assertRedirect(route('admin.categories'));

        $unused = \App\Models\Category::query()->where('name', 'Temp Gear')->firstOrFail();
        $this->actingAs($admin)->delete("/admin/categories/{$unused->id}")
            ->assertRedirect(route('admin.categories'));
        $this->assertDatabaseMissing('categories', ['id' => $unused->id]);

        // Used category (id 1 = Gloves) cannot be deleted
        $this->actingAs($admin)->delete('/admin/categories/1')
            ->assertSessionHasErrors('category');
        $this->assertDatabaseHas('categories', ['id' => 1]);
    }

    public function test_admin_actions_record_audit_logs_and_logs_filter_works(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->put('/admin/settings', [
            'shop_name' => 'Jmotor Apparel',
            'contact_phone' => '09170000000',
            'address' => '123 Rider Ave, Zamboanga City',
            'gcash_name' => 'Jmotor Apparel',
            'gcash_number' => '09170000000',
            'low_stock_threshold' => 5,
            'payment_cod_enabled' => '1',
            'payment_gcash_enabled' => '1',
        ])->assertRedirect(route('admin.settings'));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'settings.updated',
        ]);

        $this->actingAs($admin)
            ->get('/panel/logs?tab=audit&q=settings&range=today')
            ->assertOk()
            ->assertSee('settings.updated');

        // Changing GCash number requires current admin password
        $this->actingAs($admin)->put('/admin/settings', [
            'shop_name' => 'Jmotor Apparel',
            'contact_phone' => '09170000000',
            'address' => '123 Rider Ave, Zamboanga City',
            'gcash_name' => 'Jmotor Apparel',
            'gcash_number' => '9171112222',
            'low_stock_threshold' => 5,
            'payment_cod_enabled' => '1',
            'payment_gcash_enabled' => '1',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($admin)->put('/admin/settings', [
            'shop_name' => 'Jmotor Apparel',
            'contact_phone' => '09170000000',
            'address' => '123 Rider Ave, Zamboanga City',
            'gcash_name' => 'Jmotor Apparel',
            'gcash_number' => '9171112222',
            'low_stock_threshold' => 5,
            'payment_cod_enabled' => '1',
            'payment_gcash_enabled' => '1',
            'current_password' => 'Admin@12345',
        ])->assertRedirect(route('admin.settings'));

        $this->assertDatabaseHas('settings', ['gcash_number' => '09171112222']);

        // Uploading GCash QR code with admin password saves image and displays on checkout
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $qrFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('gcash-qr.png', $pngBytes);
        $this->actingAs($admin)->put('/admin/settings', [
            'shop_name' => 'Jmotor Apparel',
            'contact_phone' => '09170000000',
            'address' => '123 Rider Ave, Zamboanga City',
            'gcash_name' => 'Jmotor Apparel',
            'gcash_number' => '09171112222',
            'gcash_qr_image' => $qrFile,
            'low_stock_threshold' => 5,
            'payment_cod_enabled' => '1',
            'payment_gcash_enabled' => '1',
            'current_password' => 'Admin@12345',
        ])->assertRedirect(route('admin.settings'));

        $setting = \App\Models\Setting::current();
        $this->assertNotNull($setting->gcash_qr_image);
        $this->assertStringStartsWith('/images/settings/gcash-qr-', $setting->gcash_qr_image);
    }

    public function test_customer_can_request_return_refund_on_delivered_order(): void
    {
        $customer = User::query()->create([
            'phone' => '09176665555',
            'display_name' => 'Return Rider',
            'first_name' => 'Return',
            'last_name' => 'Rider',
            'password_hash' => 'Rider@12345',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'recipient_name' => 'Return Rider',
            'recipient_phone' => '09176665555',
            'shipping_address' => '123 Rider Ave, Zamboanga City',
            'status' => 'delivered',
            'total_amount' => 699.00,
        ]);

        \App\Models\Payment::query()->create([
            'order_id' => $order->id,
            'method' => 'gcash',
            'status' => 'paid',
            'reference_number' => 'GCASH12345',
            'amount' => 699.00,
        ]);

        $this->actingAs($customer)
            ->post("/orders/{$order->id}/return-request", [
                'reason' => 'Wrong glove size received',
            ])
            ->assertRedirect(route('orders.index', ['order' => $order->id]));

        $order->refresh();
        $this->assertSame('refund_pending', $order->latestPayment->status);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'reason' => 'Return/refund requested: Wrong glove size received',
        ]);

        // Duplicate return request is blocked
        $this->actingAs($customer)
            ->post("/orders/{$order->id}/return-request", ['reason' => 'Again'])
            ->assertSessionHasErrors('return');
    }
}
