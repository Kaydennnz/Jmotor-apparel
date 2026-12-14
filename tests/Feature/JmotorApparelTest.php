<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockLog;
use App\Models\User;
use App\Services\EmailOtpService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class JmotorApparelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_catalog_renders_seeded_products_and_category_filter(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertSee('Jmotor TrailGrip Riding Gloves');
        $response->assertSee('Jmotor Moto Badge Sticker Pack');

        $filtered = $this->get('/?category=6');
        $filtered->assertOk();
        $filtered->assertSee('Jmotor Racing Number Sticker Set');
        $filtered->assertDontSee('Jmotor TrailGrip Riding Gloves');
    }

    public function test_three_step_phone_otp_registration_and_login_flow(): void
    {
        config(['jmotor.otp_mode' => 'demo']);

        $step1 = $this->post('/register/request-code', ['phone' => '09171234567']);
        $step1->assertRedirect('/register');
        $code = session('demo_otp_code');
        $this->assertNotNull($code);

        $step2 = $this->post('/register/verify-code', [
            'phone' => '09171234567',
            'code' => $code,
        ]);
        $step2->assertRedirect('/register');
        $this->assertSame('09171234567', session('verified_phone'));

        $step3 = $this->post('/register', [
            'first_name' => 'Rider',
            'middle_name' => 'M.',
            'last_name' => 'Juan',
            'password' => 'Secret@123',
            'password_confirmation' => 'Secret@123',
        ]);
        $step3->assertRedirect('/');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'phone' => '09171234567',
            'first_name' => 'Rider',
            'middle_name' => 'M.',
            'last_name' => 'Juan',
            'display_name' => 'Rider M. Juan',
            'role' => 'customer',
        ]);
    }

    public function test_registration_rejects_composed_names_over_display_name_limit(): void
    {
        $this->withSession(['verified_phone' => '09176667777'])
            ->from(route('register'))
            ->post(route('register.submit'), [
                'first_name' => str_repeat('A', 40),
                'middle_name' => str_repeat('B', 30),
                'last_name' => str_repeat('C', 40),
                'password' => 'Rider@12345',
                'password_confirmation' => 'Rider@12345',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('first_name');

        $this->assertDatabaseMissing('users', ['phone' => '09176667777']);
    }

    public function test_registration_verify_step_renders_resend_and_change_forms_for_pending_contacts(): void
    {
        $phoneResponse = $this->withSession([
            'pending_phone' => '09171234567',
        ])->get(route('register'));

        $phoneResponse->assertOk()
            ->assertSee(route('register.request-code'))
            ->assertSee(route('register.reset'))
            ->assertSee('name="method" value="phone"', false)
            ->assertSee('name="phone" value="09171234567"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('Resend code')
            ->assertSee('Change')
            ->assertDontSee('Start over or request a new code');

        $emailResponse = $this->withSession([
            'pending_email' => 'rider@example.com',
        ])->get(route('register'));

        $emailResponse->assertOk()
            ->assertSee('name="method" value="email"', false)
            ->assertSee('name="email" value="rider@example.com"', false);
    }

    public function test_role_redirects_and_inactive_user_lockout(): void
    {
        // Admin cannot sign in on customer /login
        $this->post('/login', [
            'phone' => '09000000001',
            'password' => 'Admin@12345',
        ])->assertSessionHasErrors('phone');
        $this->assertGuest();

        // Admin signs in via /panel/login (supports username, email, or phone)
        $this->post('/panel/login', [
            'identifier' => 'admin',
            'password' => 'Admin@12345',
        ])->assertRedirect('/admin');

        // Admin visiting customer storefront is redirected to /admin
        $this->get('/')->assertRedirect('/admin');

        $this->post('/logout')->assertRedirect('/panel/login');

        $staff = User::query()->where('phone', '09000000002')->firstOrFail();
        $staff->update(['is_active' => false]);

        $this->post('/panel/login', [
            'identifier' => 'staff',
            'password' => 'Staff@12345',
        ])->assertSessionHasErrors('identifier');
        $this->assertGuest();

        // Customer cannot sign in on /panel/login
        $customer = User::factory()->create(['password_hash' => 'Rider@12345']);
        $this->post('/panel/login', [
            'identifier' => $customer->phone,
            'password' => 'Rider@12345',
        ])->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_customer_cart_checkout_and_cancellation_restore_stock_and_flag_refund(): void
    {
        $customer = User::factory()->create();
        $variant = ProductVariant::query()->firstOrFail();
        $secondVariant = ProductVariant::query()->where('id', '!=', $variant->id)->firstOrFail();
        $initialStock = $variant->stock;

        $this->actingAs($customer)
            ->post('/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 2,
            ])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post('/cart/items', [
                'variant_id' => $secondVariant->id,
                'quantity' => 1,
            ])
            ->assertRedirect();

        $lineTotal = round((float) $variant->price * 2, 2);
        $secondLineTotal = round((float) $secondVariant->price, 2);
        $cartTotal = $lineTotal + $secondLineTotal;
        $this->actingAs($customer)
            ->get('/checkout')
            ->assertOk()
            ->assertSeeInOrder([
                'Place this order?',
                $variant->product->name,
                'Size: '.($variant->size ?: 'Default size'),
                'Color: '.($variant->color ?: 'Default color'),
                'Quantity: 2',
                'Line price: ₱'.number_format($lineTotal, 2),
                $secondVariant->product->name,
                'Size: '.($secondVariant->size ?: 'Default size'),
                'Color: '.($secondVariant->color ?: 'Default color'),
                'Quantity: 1',
                'Line price: ₱'.number_format($secondLineTotal, 2),
                'Total: ₱'.number_format($cartTotal, 2),
            ])
            ->assertSee(
                'Line price: ₱'.number_format($secondLineTotal, 2)."\nTotal: ₱".number_format($cartTotal, 2)
            );

        $this->actingAs($customer)
            ->post('/checkout', [
                'recipient_name' => 'Kayden Rider',
                'recipient_phone' => '09181112222',
                'street_address' => '45 Moto St',
                'barangay' => 'San Antonio',
                'city' => 'Pasig',
                'province' => 'Metro Manila',
                'postal_code' => '1605',
                'payment_method' => 'card',
            ])
            ->assertRedirect();

        $this->assertSame($initialStock - 2, $variant->fresh()->stock);

        $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'method' => 'card',
            'status' => 'paid',
            'reference_number' => 'SIMULATED',
        ]);

        // Cancel order -> restores stock & sets paid card payment to refund_pending
        $this->actingAs($customer)
            ->post("/orders/{$order->id}/cancel", ['reason' => 'Ordered wrong size'])
            ->assertRedirect();

        $this->assertSame($initialStock, $variant->fresh()->stock);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => 'refund_pending',
        ]);
    }

    public function test_unverified_customer_cannot_use_cod_but_other_methods_are_available(): void
    {
        $customer = User::factory()->create([
            'phone' => '09171234567',
            'phone_verified' => false,
        ]);
        $variant = ProductVariant::query()->firstOrFail();
        $this->actingAs($customer)
            ->post('/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 1,
            ])
            ->assertRedirect();

        $checkout = $this->actingAs($customer)
            ->get('/checkout')
            ->assertOk()
            ->assertSee('Verify your phone number to use Cash on Delivery')
            ->assertSee(route('account.show'), false)
            ->assertSee('GCash')
            ->assertSee('Card (Simulated Demo)');
        $this->assertSame(
            1,
            preg_match(
                '/<input[^>]*name="payment_method"[^>]*value="cod"[^>]*disabled[^>]*>/',
                $checkout->getContent()
            )
        );

        $checkoutData = [
            'recipient_name' => 'Unverified Buyer',
            'recipient_phone' => '09998887777',
            'street_address' => '1 Delivery Lane',
            'barangay' => 'San Antonio',
            'city' => 'Pasig',
            'province' => 'Metro Manila',
            'postal_code' => '1605',
        ];

        $this->actingAs($customer)
            ->post('/checkout', array_merge($checkoutData, [
                'payment_method' => 'cod',
            ]))
            ->assertSessionHasErrors([
                'payment_method' => 'Verify your phone number to use Cash on Delivery.',
            ]);
        $this->assertDatabaseCount('orders', 0);

        $this->actingAs($customer)
            ->post('/checkout', array_merge($checkoutData, [
                'payment_method' => 'card',
            ]))
            ->assertRedirect('/orders');

        $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('card', $order->payments()->firstOrFail()->method);
    }

    public function test_delivery_notes_are_optional_limited_and_snapshotted_on_orders(): void
    {
        $customer = User::factory()->create();
        $addressData = [
            'recipient_name' => 'Delivery Note Buyer',
            'recipient_phone' => '09181112222',
            'street_address' => '45 Moto St',
            'barangay' => 'San Antonio',
            'city' => 'Pasig',
            'province' => 'Metro Manila',
            'postal_code' => '1605',
        ];

        $this->actingAs($customer)
            ->put('/account/address', array_merge($addressData, [
                'delivery_note' => str_repeat('x', 256),
            ]))
            ->assertSessionHasErrors('delivery_note');

        $savedNote = 'Call when outside.';
        $this->actingAs($customer)
            ->put('/account/address', array_merge($addressData, [
                'delivery_note' => $savedNote,
            ]))
            ->assertRedirect('/account');
        $this->assertSame(
            $savedNote,
            Address::query()->where('user_id', $customer->id)->firstOrFail()->delivery_note
        );

        $variant = ProductVariant::query()->firstOrFail();
        $this->actingAs($customer)
            ->post('/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 1,
            ])
            ->assertRedirect();

        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertSee($savedNote);
        $this->actingAs($customer)
            ->get('/checkout')
            ->assertOk()
            ->assertSee($savedNote);

        $deliveryNote = 'Leave at the side gate <b>not the front door</b>.';
        $checkoutData = array_merge($addressData, [
            'payment_method' => 'cod',
        ]);
        $this->actingAs($customer)
            ->post('/checkout', array_merge($checkoutData, [
                'delivery_note' => str_repeat('x', 256),
            ]))
            ->assertSessionHasErrors('delivery_note');
        $this->assertDatabaseCount('orders', 0);

        $this->actingAs($customer)
            ->post('/checkout', array_merge($checkoutData, [
                'delivery_note' => $deliveryNote,
            ]))
            ->assertRedirect('/orders');

        $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertSame($deliveryNote, $order->delivery_note);
        $this->assertSame(
            $deliveryNote,
            Address::query()->where('user_id', $customer->id)->firstOrFail()->delivery_note
        );

        $this->actingAs($customer)
            ->put('/account/address', array_merge($addressData, [
                'delivery_note' => 'Updated after purchase.',
            ]))
            ->assertRedirect('/account');
        $this->assertSame($deliveryNote, $order->fresh()->delivery_note);

        $escapedNote = htmlspecialchars($deliveryNote, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $this->actingAs($customer)
            ->get('/orders')
            ->assertOk()
            ->assertSee('Delivery note:', false)
            ->assertSee($escapedNote, false)
            ->assertDontSee($deliveryNote, false);

        $staff = User::query()->where('role', 'staff')->firstOrFail();
        $this->actingAs($staff)
            ->get(route('staff.orders', ['view' => $order->id]))
            ->assertOk()
            ->assertSee('Delivery note:', false)
            ->assertSee($escapedNote, false)
            ->assertDontSee($deliveryNote, false);

        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin)
            ->get(route('admin.orders', ['view' => $order->id]))
            ->assertOk()
            ->assertSee('Delivery note:', false)
            ->assertSee($escapedNote, false)
            ->assertDontSee($deliveryNote, false);

        $this->actingAs($admin)
            ->get("/panel/orders/{$order->id}/receipt")
            ->assertOk()
            ->assertSee('Delivery note:', false)
            ->assertSee($escapedNote, false)
            ->assertDontSee($deliveryNote, false);
    }

    public function test_staff_gcash_verification_order_fulfillment_and_stock_adjustment(): void
    {
        $customer = User::factory()->create();
        $staff = User::query()->where('role', 'staff')->firstOrFail();
        $variant = ProductVariant::query()->firstOrFail();

        $this->actingAs($customer)->post('/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->post('/checkout', [
            'recipient_name' => 'GCash Buyer',
            'recipient_phone' => '09192223333',
            'street_address' => '10 Main Rd',
            'barangay' => 'Bagumbayan',
            'city' => 'Quezon City',
            'province' => 'Metro Manila',
            'postal_code' => '1110',
            'payment_method' => 'gcash',
            'reference_number' => 'GC-99887766',
        ]);

        $order = Order::query()->where('user_id', $customer->id)->firstOrFail();

        // Confirm order
        $this->actingAs($staff)
            ->post("/panel/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertSessionHasNoErrors();

        // Shipping before GCash verification must fail
        $this->actingAs($staff)
            ->post("/panel/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertSessionHasErrors('order');

        // Verify GCash payment, then ship -> out_for_delivery -> deliver
        $this->actingAs($staff)
            ->post("/panel/orders/{$order->id}/mark-paid")
            ->assertSessionHasNoErrors();

        foreach (['shipped', 'out_for_delivery', 'delivered'] as $next) {
            $this->actingAs($staff)
                ->post("/panel/orders/{$order->id}/status", ['status' => $next])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('paid', Payment::query()->where('order_id', $order->id)->firstOrFail()->status);

        // Staff stock update logs to stock_logs
        $this->actingAs($staff)
            ->patch("/staff/variants/{$variant->id}/stock", [
                'stock' => 42,
                'reason' => 'Supplier restock',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(42, $variant->fresh()->stock);
        $this->assertDatabaseHas('stock_logs', [
            'variant_id' => $variant->id,
            'new_stock' => 42,
            'reason' => 'Supplier restock',
        ]);
    }

    public function test_admin_dashboard_products_staff_reports_csv_and_settings(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Dashboard');
        $this->actingAs($admin)->get('/admin/products')->assertOk()->assertSee('Products & Stock');
        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('Total sales (delivered)');

        $csv = $this->actingAs($admin)->get('/admin/reports/export?range=all');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));

        // Create product with initial variant
        $this->actingAs($admin)
            ->post('/admin/products', [
                'name' => 'Jmotor Carbon Helmet Visor',
                'description' => 'Anti-scratch tinted visor.',
                'category_id' => 1,
                'variants' => [
                    ['size' => 'Standard', 'color' => 'Smoke', 'price' => 1450, 'stock' => 9],
                ],
            ])
            ->assertRedirect('/admin/products');

        $newProduct = Product::query()->where('name', 'Jmotor Carbon Helmet Visor')->firstOrFail();
        $newVariant = $newProduct->variants()->firstOrFail();

        // Changing variant stock without reason fails; with reason logs StockLog
        $this->actingAs($admin)
            ->patch("/admin/variants/{$newVariant->id}", [
                'size' => 'Standard',
                'color' => 'Smoke',
                'price' => 1450,
                'stock' => 15,
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin)
            ->patch("/admin/variants/{$newVariant->id}", [
                'size' => 'Standard',
                'color' => 'Smoke',
                'price' => 1500,
                'stock' => 15,
                'reason' => 'Initial warehouse recount',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, StockLog::query()->where('variant_id', $newVariant->id)->count());

        // Disable GCash in settings and confirm Setting::current() reflects it
        $this->actingAs($admin)
            ->put('/admin/settings', [
                'shop_name' => 'Jmotor Apparel PH',
                'contact_phone' => '09171112222',
                'address' => '88 Katipunan Ave, QC',
                'gcash_name' => 'Jmotor PH',
                'gcash_number' => '09173334444',
                'low_stock_threshold' => 8,
                'payment_cod_enabled' => '1',
                'payment_card_enabled' => '1',
                'current_password' => 'Admin@12345',
            ])
            ->assertRedirect('/admin/settings');

        $settings = Setting::current();
        $this->assertSame('Jmotor Apparel PH', $settings->shop_name);
        $this->assertFalse($settings->payment_gcash_enabled);
        $this->assertSame(8, $settings->low_stock_threshold);

        // Self-deactivation blocked
        $this->actingAs($admin)
            ->patch("/admin/staff/{$admin->id}/active", ['active' => '0'])
            ->assertSessionHasErrors('staff');
    }

    public function test_navbar_search_price_sort_faq_categories_staff_edit_and_packing_slip(): void
    {
        // Search & sort on storefront + FAQ
        $this->get('/?q=Gloves&sort=price_asc')
            ->assertOk()
            ->assertSee('Jmotor TrailGrip Riding Gloves')
            ->assertDontSee('Jmotor Moto Badge Sticker Pack');

        $this->get('/faq')
            ->assertOk()
            ->assertSee('Frequently Asked Questions');

        // Admin category management & staff edit
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $staff = User::query()->where('role', 'staff')->firstOrFail();

        $staff->update([
            'first_name' => 'Updated',
            'middle_name' => 'Staff',
            'last_name' => 'Name',
        ]);
        $this->actingAs($staff)
            ->patch('/panel/account/profile', [
                'display_name' => 'Self Updated Staff',
                'email' => $staff->email,
            ])
            ->assertRedirect('/panel/account');
        $this->assertNull($staff->fresh()->first_name);
        $this->assertNull($staff->fresh()->middle_name);
        $this->assertNull($staff->fresh()->last_name);

        $staff->update([
            'first_name' => 'Updated',
            'middle_name' => 'Staff',
            'last_name' => 'Name',
        ]);
        $this->actingAs($admin)
            ->post('/admin/categories', ['name' => 'Helmets'])
            ->assertRedirect('/admin/categories');
        $this->assertDatabaseHas('categories', ['name' => 'Helmets']);

        $this->actingAs($admin)
            ->patch("/admin/staff/{$staff->id}", [
                'display_name' => 'Updated Staff Name',
                'phone' => $staff->phone,
                'password' => 'NewStaff@123',
            ])
            ->assertRedirect('/admin/staff');
        $this->assertSame('Updated Staff Name', $staff->fresh()->display_name);
        $this->assertNull($staff->fresh()->first_name);
        $this->assertNull($staff->fresh()->middle_name);
        $this->assertNull($staff->fresh()->last_name);

        // Packing slip view accessible by staff
        $customer = User::factory()->create();
        $variant = ProductVariant::query()->firstOrFail();
        $this->actingAs($customer)->post('/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);
        $this->actingAs($customer)->post('/checkout', [
            'recipient_name' => 'Slip Buyer',
            'recipient_phone' => '09175556666',
            'street_address' => '1 Rider St',
            'barangay' => 'Bagong Pag-asa',
            'city' => 'Quezon City',
            'province' => 'Metro Manila',
            'postal_code' => '1105',
            'payment_method' => 'cod',
        ]);
        $order = Order::query()->where('user_id', $customer->id)->firstOrFail();

        $this->actingAs($admin)
            ->get("/panel/orders/{$order->id}/receipt")
            ->assertOk()
            ->assertSee('Packing Slip')
            ->assertSee('Slip Buyer');
    }

    public function test_customer_account_settings_and_sidebar_render(): void
    {
        $customer = User::factory()->create([
            'display_name' => 'Old Name',
            'email' => 'account.rider@example.com',
        ]);

        $this->actingAs($customer)
            ->get('/')
            ->assertOk()
            ->assertSee('customer-drawer')
            ->assertSee('Account Settings');

        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertSee('Account Settings')
            ->assertSee('Current name:')
            ->assertSee('Old Name')
            ->assertSeeInOrder([
                'New login phone number (requires OTP verification)',
                'Send verification code',
            ])
            ->assertSeeInOrder([
                'Default Shipping Address',
                'Save address',
            ]);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'first_name' => '',
                'middle_name' => '',
                'last_name' => '',
                'email' => 'account.rider@example.com',
            ])
            ->assertRedirect('/account');
        $this->assertSame('Old Name', $customer->fresh()->display_name);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'first_name' => 'New',
                'middle_name' => 'Rider',
                'last_name' => 'Name',
                'email' => 'account.rider@example.com',
            ])
            ->assertRedirect('/account');
        $this->assertSame('New Rider Name', $customer->fresh()->display_name);
        $this->assertSame('New', $customer->fresh()->first_name);
        $this->assertSame('Rider', $customer->fresh()->middle_name);
        $this->assertSame('Name', $customer->fresh()->last_name);
        $this->assertSame('account.rider@example.com', $customer->fresh()->email);

        $customerWithoutEmail = User::factory()->create(['email' => null]);
        $this->actingAs($customerWithoutEmail)
            ->patch('/account/profile', [
                'first_name' => 'No Email',
                'middle_name' => '',
                'last_name' => 'Change',
                'email' => '',
            ])
            ->assertRedirect('/account')
            ->assertSessionHas('status', 'Profile updated.');
        $this->assertSame('No Email Change', $customerWithoutEmail->fresh()->display_name);
        $this->assertNull($customerWithoutEmail->fresh()->email);

        $this->actingAs($customer)
            ->patch('/account/password', [
                'current_password' => 'Password@123',
                'password' => 'RiderNew@123',
                'password_confirmation' => 'RiderNew@123',
            ])
            ->assertRedirect('/account');

        $this->actingAs($customer)
            ->put('/account/address', [
                'recipient_name' => 'New Rider Name',
                'recipient_phone' => '09178889999',
                'street_address' => '99 Highway Rd',
                'barangay' => 'San Roque',
                'city' => 'Marikina',
                'province' => 'Metro Manila',
                'postal_code' => '1800',
            ])
            ->assertRedirect('/account');

        $this->assertDatabaseHas('addresses', [
            'user_id' => $customer->id,
            'city' => 'Marikina',
        ]);

        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertSeeInOrder([
                'Default Shipping Address',
                'Save changes',
            ]);
    }

    public function test_buy_now_places_order_without_touching_existing_cart(): void
    {
        $customer = User::factory()->create();
        $variants = ProductVariant::query()->take(2)->get();
        $cartVariant = $variants[0];
        $buyNowVariant = $variants[1];
        $initialBuyNowStock = $buyNowVariant->stock;

        // Put one item in the cart first
        $this->actingAs($customer)
            ->post('/cart/items', ['variant_id' => $cartVariant->id, 'quantity' => 1]);

        // Buy Now a different item
        $this->actingAs($customer)
            ->post('/buy-now', ['variant_id' => $buyNowVariant->id, 'quantity' => 2])
            ->assertRedirect('/checkout?buy_now=1');

        $buyNowLineTotal = round((float) $buyNowVariant->price * 2, 2);
        $this->actingAs($customer)
            ->get('/checkout?buy_now=1')
            ->assertOk()
            ->assertSee('Province / Metro Area')
            ->assertSeeInOrder([
                'Place this order?',
                $buyNowVariant->product->name,
                'Size: '.($buyNowVariant->size ?: 'Default size'),
                'Color: '.($buyNowVariant->color ?: 'Default color'),
                'Quantity: 2',
                'Line price: ₱'.number_format($buyNowLineTotal, 2),
                'Total: ₱'.number_format($buyNowLineTotal, 2),
            ]);

        $this->actingAs($customer)
            ->post('/checkout', [
                'buy_now' => '1',
                'recipient_name' => 'Zamboanga Rider',
                'recipient_phone' => '09171239999',
                'house_lot' => 'Lot 8 Blk 3',
                'street_name' => '123 Rider Ave',
                'barangay' => 'Cabaluay',
                'city' => 'Zamboanga City',
                'province' => 'Zamboanga City (Independent City)',
                'postal_code' => '7000',
                'payment_method' => 'cod',
            ])
            ->assertRedirect();

        $this->assertSame($initialBuyNowStock - 2, $buyNowVariant->fresh()->stock);
        $this->assertDatabaseHas('cart_items', [
            'user_id' => $customer->id,
            'variant_id' => $cartVariant->id,
            'quantity' => 1,
        ]);
    }

    public function test_optional_email_registration_profile_update_and_password_reset(): void
    {
        $phone = '09178889900';

        $this->post('/register/request-code', ['phone' => $phone])
            ->assertRedirect('/register');

        $demoCode = session('demo_otp_code');
        $this->post('/register/verify-code', [
            'phone' => $phone,
            'code' => $demoCode,
        ])->assertRedirect('/register');

        $this->post('/register', [
            'first_name' => 'Juan',
            'middle_name' => 'Cruz',
            'last_name' => 'Reyes',
            'email' => 'Juan.Reyes@Example.com',
            'password' => 'Rider@12345',
            'password_confirmation' => 'Rider@12345',
        ])->assertRedirect('/');

        $user = User::query()->where('phone', $phone)->firstOrFail();
        $this->assertSame('juan.reyes@example.com', $user->email);
        $this->assertSame('Juan', $user->first_name);
        $this->assertSame('Cruz', $user->middle_name);
        $this->assertSame('Reyes', $user->last_name);

        // Request an email change and verify it before saving the new address.
        $this->actingAs($user)
            ->patch('/account/profile', [
                'email' => 'juan.new@example.com',
                'current_password' => 'Rider@12345',
            ])
            ->assertRedirect('/account')
            ->assertSessionHasErrors('email');
        $this->assertSame('juan.reyes@example.com', $user->fresh()->email);

        $emailChangeCode = session('demo_email_change_otp_code');
        $this->actingAs($user)
            ->post('/account/email/verify', ['code' => $emailChangeCode])
            ->assertRedirect('/account');
        $this->assertSame('juan.new@example.com', $user->fresh()->email);

        // Logout and request password reset (offline/log fallback)
        $this->post('/logout')->assertRedirect('/login');
        config(['mail.default' => 'log']);

        $this->post('/forgot-password', ['email' => 'juan.new@example.com'])
            ->assertSessionHas('status');

        $demoResetUrl = session('demo_reset_url');
        $this->assertNotEmpty($demoResetUrl);

        $parsed = parse_url($demoResetUrl);
        $token = basename($parsed['path']);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'juan.new@example.com',
            'password' => 'NewRider@123',
            'password_confirmation' => 'NewRider@123',
        ])->assertRedirect('/login');

        $this->post('/login', [
            'phone' => $phone,
            'password' => 'NewRider@123',
        ])->assertRedirect('/');
    }

    public function test_customer_name_parts_are_optional_until_a_name_change_and_must_fit_display_name(): void
    {
        $customer = User::factory()->create(['display_name' => 'Legacy Whole Name']);

        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertSee('Current name:')
            ->assertSee('Legacy Whole Name')
            ->assertSee('name="first_name"', false)
            ->assertSee('autocomplete="given-name"', false)
            ->assertSee('value=""', false);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'first_name' => '',
                'middle_name' => 'Middle',
                'last_name' => '',
            ])
            ->assertSessionHasErrors(['first_name', 'last_name']);
        $this->assertSame('Legacy Whole Name', $customer->fresh()->display_name);
        $this->assertNull($customer->fresh()->first_name);

        $firstName = str_repeat('A', 40);
        $middleName = str_repeat('B', 30);
        $lastName = str_repeat('C', 28);
        $this->actingAs($customer)
            ->patch('/account/profile', [
                'first_name' => $firstName,
                'middle_name' => $middleName,
                'last_name' => $lastName,
            ])
            ->assertRedirect('/account');

        $expectedName = $firstName.' '.$middleName.' '.$lastName;
        $this->assertSame(100, mb_strlen($expectedName));
        $this->assertSame($expectedName, $customer->fresh()->display_name);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'first_name' => $firstName,
                'middle_name' => $middleName,
                'last_name' => str_repeat('C', 29),
            ])
            ->assertSessionHasErrors('last_name');
        $this->assertSame($expectedName, $customer->fresh()->display_name);
    }

    public function test_registration_shows_validation_error_for_email_without_domain_ending(): void
    {
        $response = $this->followingRedirects()->withSession([
            'verified_phone' => '09170000001',
        ])->from(route('register'))->post(route('register.submit'), [
            'display_name' => 'Malformed Email Rider',
            'email' => 'name@gmail',
            'password' => 'Rider@12345',
            'password_confirmation' => 'Rider@12345',
        ]);

        $response->assertOk()
            ->assertSee('The email field must be a valid email address.');
        $this->assertDatabaseMissing('users', ['email' => 'name@gmail']);
    }

    public function test_account_profile_shows_validation_error_for_email_without_domain_ending(): void
    {
        $user = User::factory()->create(['email' => 'rider@example.com']);

        $response = $this->followingRedirects()->actingAs($user)
            ->from(route('account.show'))
            ->patch(route('account.profile'), [
                'email' => 'name@gmail',
            ]);

        $response->assertOk()
            ->assertSee('The email field must be a valid email address.');
        $this->assertSame('rider@example.com', $user->fresh()->email);
    }

    public function test_staff_and_admin_can_view_activity_logs_and_customers_cannot(): void
    {
        $customer = User::factory()->create();
        $staff = User::query()->where('role', 'staff')->firstOrFail();
        $admin = User::query()->where('role', 'admin')->firstOrFail();

        $this->actingAs($customer)
            ->get('/panel/logs')
            ->assertForbidden();

        $this->actingAs($staff)
            ->get('/panel/logs?tab=orders')
            ->assertOk()
            ->assertSee('Activity & Audit Logs');

        $this->actingAs($admin)
            ->get('/panel/logs?tab=stock')
            ->assertOk()
            ->assertSee('Stock Adjustment Logs');
    }

    public function test_admin_customer_management_settings_guard_and_reports_upgrade(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $customer = User::factory()->create(['display_name' => 'Rico Rider']);

        $this->actingAs($admin)
            ->get('/admin/customers?q=Rico')
            ->assertOk()
            ->assertSee('Rico Rider');

        $this->actingAs($admin)
            ->patch("/admin/customers/{$customer->id}/active", ['is_active' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($customer->fresh()->is_active);

        $this->actingAs($admin)
            ->put('/admin/settings', [
                'shop_name' => 'Jmotor Apparel',
                'contact_phone' => '09170000001',
                'address' => 'Zamboanga City',
                'gcash_name' => 'Jmotor',
                'gcash_number' => '09170000002',
                'low_stock_threshold' => 5,
            ])
            ->assertSessionHasErrors('payment_cod_enabled');

        $this->actingAs($admin)
            ->get('/admin/reports')
            ->assertOk()
            ->assertSee('Low-stock inventory alert')
            ->assertSee('Cancelled');
    }

    public function test_verified_product_review_requires_delivered_order_and_displays_on_catalog(): void
    {
        $customer = User::factory()->create(['display_name' => 'Marco Reviewer']);
        $staff = User::query()->where('role', 'staff')->firstOrFail();
        $variant = ProductVariant::query()->where('is_active', true)->where('stock', '>', 2)->firstOrFail();

        $this->actingAs($customer)->post('/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->post('/checkout', [
            'recipient_name' => 'Marco Reviewer',
            'recipient_phone' => '09171112233',
            'street_address' => '22 Rider Blvd',
            'barangay' => 'Cabaluay',
            'city' => 'Zamboanga City',
            'province' => 'Zamboanga City (Independent City)',
            'postal_code' => '7000',
            'payment_method' => 'cod',
        ])->assertRedirect('/orders');

        $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
        $orderItem = $order->items()->firstOrFail();

        // Cannot review before delivered
        $this->actingAs($customer)
            ->post("/orders/items/{$orderItem->id}/review", [
                'rating' => 5,
                'comment' => 'Too early',
            ])
            ->assertSessionHasErrors('review');

        foreach (['confirmed', 'shipped', 'out_for_delivery', 'delivered'] as $next) {
            $this->actingAs($staff)
                ->post("/panel/orders/{$order->id}/status", ['status' => $next])
                ->assertSessionHasNoErrors();
        }

        $this->actingAs($customer)
            ->post("/orders/items/{$orderItem->id}/review", [
                'rating' => 5,
                'tags' => ['Good quality', 'Delivered safely'],
                'comment' => 'Fits great and arrived fast!',
            ])
            ->assertRedirect('/orders');

        $this->assertDatabaseHas('product_reviews', [
            'order_item_id' => $orderItem->id,
            'rating' => 5,
            'comment' => 'Fits great and arrived fast!',
        ]);

        $this->actingAs($customer)
            ->get('/orders')
            ->assertOk()
            ->assertSee('Reviewed')
            ->assertSee('5/5');

        // Duplicate review on same item is blocked
        $this->actingAs($customer)
            ->post("/orders/items/{$orderItem->id}/review", ['rating' => 4])
            ->assertSessionHasErrors('review');

        // Storefront shows rating and review text
        $this->actingAs($customer)
            ->get('/')
            ->assertOk()
            ->assertSee('5.0 (1)')
            ->assertSee('Fits great and arrived fast!');
    }

    public function test_admin_can_archive_and_restore_product_with_archive_filters(): void
    {
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $product = Product::query()->where('is_active', true)->firstOrFail();

        $this->actingAs($admin)
            ->patch("/admin/products/{$product->id}/active", ['active' => '0'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($product->fresh()->is_active);

        // Hidden from customer storefront and active list, visible in archived list
        $customer = User::factory()->create();
        $this->actingAs($customer)->get('/')->assertOk()->assertDontSee($product->name);
        $this->actingAs($admin)->get('/admin/products?status=archived')->assertOk()->assertSee($product->name);

        // Restore product
        $this->actingAs($admin)
            ->patch("/admin/products/{$product->id}/active", ['active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($product->fresh()->is_active);
        $this->actingAs($customer)->get('/')->assertOk()->assertSee($product->name);
    }

    public function test_login_supports_phone_or_email_and_customer_can_change_phone_via_otp(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Welcome to Jmotor')
            ->assertDontSee('Welcome back');

        $customer = User::factory()->create([
            'phone' => '09172223344',
            'email' => 'rider.login@example.com',
            'password_hash' => 'Rider@12345',
        ]);

        // Login with email
        $this->post('/login', [
            'phone' => 'rider.login@example.com',
            'password' => 'Rider@12345',
        ])->assertRedirect('/');

        $this->actingAs($customer)
            ->post('/account/phone/request-code', [
                'new_phone' => '09189998877',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($customer)
            ->post('/account/phone/request-code', [
                'new_phone' => '09189998877',
                'current_password' => 'WrongPassword@123',
            ])
            ->assertSessionHasErrors('current_password');

        // Request phone change OTP
        $this->actingAs($customer)
            ->post('/account/phone/request-code', [
                'new_phone' => '09189998877',
                'current_password' => 'Rider@12345',
            ])
            ->assertRedirect('/account');

        $demoCode = session('demo_phone_otp_code');
        $this->assertNotEmpty($demoCode);

        $this->actingAs($customer)
            ->post('/account/phone/verify', ['code' => $demoCode])
            ->assertRedirect('/account');

        $this->assertSame('09189998877', $customer->fresh()->phone);
    }

    public function test_customer_email_change_requires_password_and_verification_and_removal_requires_password(): void
    {
        config([
            'jmotor.otp_mode' => 'demo',
            'mail.default' => 'array',
        ]);
        $customer = User::factory()->create([
            'display_name' => 'Email Rider',
            'email' => 'old.rider@example.com',
            'password_hash' => 'Password@123',
        ]);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'email' => 'new.rider@example.com',
            ])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('old.rider@example.com', $customer->fresh()->email);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'email' => 'new.rider@example.com',
                'current_password' => 'WrongPassword@123',
            ])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('old.rider@example.com', $customer->fresh()->email);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'email' => 'new.rider@example.com',
                'current_password' => 'Password@123',
            ])
            ->assertRedirect('/account')
            ->assertSessionHasErrors([
                'email' => 'We could not send a verification code. Please try again.',
            ]);

        $this->assertSame('old.rider@example.com', $customer->fresh()->email);
        $this->assertSame('new.rider@example.com', session('pending_email_change'));
        $demoCode = session('demo_email_change_otp_code');
        $this->assertNotEmpty($demoCode);

        $this->actingAs($customer)
            ->post('/account/email/request-code', [
                'current_password' => 'Password@123',
            ])
            ->assertSessionHasErrors([
                'email' => 'We could not send a verification code. Please try again.',
            ]);
        $this->assertFalse(Cache::has(
            'email_change_otp_cooldown:'.$customer->id.':'.sha1('new.rider@example.com')
        ));

        $this->actingAs($customer)
            ->post('/account/email/verify', ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertSame('old.rider@example.com', $customer->fresh()->email);

        $demoCode = session('demo_email_change_otp_code');
        $this->actingAs($customer)
            ->post('/account/email/verify', ['code' => $demoCode])
            ->assertRedirect('/account')
            ->assertSessionHas('status', 'Email address updated.');
        $this->assertSame('new.rider@example.com', $customer->fresh()->email);
        $this->assertSame('Email Rider', $customer->fresh()->display_name);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'email' => '',
                'current_password' => 'WrongPassword@123',
            ])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('new.rider@example.com', $customer->fresh()->email);

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'email' => '',
                'current_password' => 'Password@123',
            ])
            ->assertRedirect('/account');
        $this->assertNull($customer->fresh()->email);
        $this->assertSame('Email Rider', $customer->fresh()->display_name);
    }

    public function test_email_change_delivery_cooldown_attempt_limit_and_expiry(): void
    {
        config(['mail.default' => 'array']);
        $codes = [];
        $this->mock(EmailOtpService::class)
            ->shouldReceive('sendOtp')
            ->twice()
            ->andReturnUsing(function (string $email, string $code, string $subject) use (&$codes): bool {
                $codes[] = $code;

                return true;
            });

        $customer = User::factory()->create([
            'email' => 'before.rider@example.com',
            'password_hash' => 'Password@123',
        ]);
        $email = 'after.rider@example.com';

        $this->actingAs($customer)
            ->patch('/account/profile', [
                'email' => $email,
                'current_password' => 'Password@123',
            ])
            ->assertRedirect('/account')
            ->assertSessionHas(
                'status',
                'Verification code sent to '.$email.'. Your current email remains unchanged until you verify it.'
            );
        $this->assertSame('before.rider@example.com', $customer->fresh()->email);

        $this->actingAs($customer)
            ->post('/account/email/request-code', [
                'current_password' => 'Password@123',
            ])
            ->assertSessionHasErrors([
                'email' => 'Please wait 60 seconds before requesting another verification code.',
            ]);

        $wrongCode = $codes[0] === '000000' ? '111111' : '000000';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($customer)
                ->post('/account/email/verify', ['code' => $wrongCode])
                ->assertSessionHasErrors('code');
        }

        $this->actingAs($customer)
            ->post('/account/email/verify', ['code' => $codes[0]])
            ->assertSessionHasErrors([
                'code' => 'Too many verification attempts. Request a new code.',
            ]);
        $this->assertSame('before.rider@example.com', $customer->fresh()->email);

        $this->travel(61)->seconds();
        $this->actingAs($customer)
            ->post('/account/email/request-code', [
                'current_password' => 'Password@123',
            ])
            ->assertSessionHas('status');

        $this->travel(5)->minutes();
        $this->travel(1)->seconds();
        $this->actingAs($customer)
            ->post('/account/email/verify', ['code' => $codes[1]])
            ->assertSessionHasErrors([
                'code' => 'Verification code is invalid or expired.',
            ]);
        $this->assertSame('before.rider@example.com', $customer->fresh()->email);
    }

    public function test_registration_email_send_failure_is_visible_and_can_be_retried_immediately(): void
    {
        config([
            'jmotor.otp_mode' => 'demo',
            'mail.default' => 'array',
        ]);
        $email = 'retry.rider@example.com';
        $cooldownKey = 'email_otp_cooldown:'.sha1($email);

        $this->followingRedirects()
            ->from('/register')
            ->post('/register/request-code', [
                'method' => 'email',
                'email' => $email,
            ])
            ->assertOk()
            ->assertSee('We could not send a verification code. Please try again.')
            ->assertDontSee('Please wait 60 seconds');

        $this->assertNotEmpty(session('demo_otp_code'));
        $this->assertFalse(Cache::has($cooldownKey));

        $this->followingRedirects()
            ->from('/register')
            ->post('/register/request-code', [
                'method' => 'email',
                'email' => $email,
            ])
            ->assertOk()
            ->assertSee('We could not send a verification code. Please try again.')
            ->assertDontSee('Please wait 60 seconds');
        $this->assertFalse(Cache::has($cooldownKey));
    }

    public function test_registration_email_is_reported_sent_only_after_delivery_is_accepted(): void
    {
        $this->mock(EmailOtpService::class)
            ->shouldReceive('sendOtp')
            ->once()
            ->andReturn(true);

        $email = 'sent.rider@example.com';
        $this->post('/register/request-code', [
            'method' => 'email',
            'email' => $email,
        ])->assertRedirect('/register')
            ->assertSessionHas('status', 'Verification code sent to '.$email.'.')
            ->assertSessionHasNoErrors();

        $this->assertTrue(Cache::has('email_otp_cooldown:'.sha1($email)));
    }

    public function test_email_registration_plus63_checkout_staff_username_panel_account_and_admin_transfer(): void
    {
        // Email registration with Brevo/demo fallback
        config(['mail.default' => 'log']);
        $this->post('/register/request-code', [
            'method' => 'email',
            'email' => 'email.rider@example.com',
        ])->assertRedirect('/register');

        $emailCode = session('demo_otp_code');
        $this->assertNotEmpty($emailCode);

        $this->post('/register/verify-code', ['code' => $emailCode])
            ->assertRedirect('/register');

        $this->post('/register', [
            'first_name' => 'Elena',
            'last_name' => 'Santos',
            'password' => 'Rider@12345',
            'password_confirmation' => 'Rider@12345',
        ])->assertRedirect('/');

        $emailUser = User::query()->where('email', 'email.rider@example.com')->firstOrFail();
        $this->assertNull($emailUser->phone);

        // Checkout with +63 10-digit input normalizes to 09XXXXXXXXX
        $variant = ProductVariant::query()->where('is_active', true)->where('stock', '>', 1)->firstOrFail();
        $this->actingAs($emailUser)->post('/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);
        $this->actingAs($emailUser)->post('/checkout', [
            'recipient_name' => 'Elena Santos',
            'recipient_phone' => '9175554433',
            'street_address' => '55 Moto St',
            'barangay' => 'Cabaluay',
            'city' => 'Zamboanga City',
            'province' => 'Zamboanga City (Independent City)',
            'postal_code' => '7000',
            'payment_method' => 'card',
        ])->assertRedirect('/orders');

        $this->assertDatabaseHas('orders', [
            'user_id' => $emailUser->id,
            'recipient_phone' => '09175554433',
        ]);

        // Admin creates staff with username only (no phone)
        $admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->actingAs($admin)->post('/admin/staff', [
            'display_name' => 'Staff Username Only',
            'username' => 'staff_user1',
            'password' => 'Staff@12345',
        ])->assertRedirect('/admin/staff');

        $this->post('/logout');

        // Staff logs in via /panel/login -> forced to /panel/first-setup
        $this->post('/panel/login', [
            'identifier' => 'staff_user1',
            'password' => 'Staff@12345',
        ])->assertRedirect('/panel/first-setup');

        // Blocked from /staff until first setup is completed
        $this->get('/staff')->assertRedirect('/panel/first-setup');

        $this->post('/panel/first-setup/send-code', [
            'email' => 'staff.user1@example.com',
        ])->assertRedirect('/panel/first-setup');

        $setupCode = session('demo_staff_setup_code');
        $this->assertNotEmpty($setupCode);

        $this->post('/panel/first-setup/complete', [
            'code' => $setupCode,
            'password' => 'StaffPrivate@123',
            'password_confirmation' => 'StaffPrivate@123',
        ])->assertRedirect('/staff');

        $this->get('/staff')->assertOk();

        $this->patch('/panel/account/password', [
            'current_password' => 'StaffPrivate@123',
            'password' => 'StaffNew@123',
            'password_confirmation' => 'StaffNew@123',
        ])->assertRedirect('/panel/account');

        // Admin transfers ownership and deactivates old admin
        $this->post('/logout');
        $this->actingAs($admin)->post('/admin/staff/transfer-admin', [
            'mode' => 'create',
            'transfer_action' => 'deactivate_self',
            'display_name' => 'New Owner',
            'username' => 'owner_new',
            'password' => 'Owner@12345',
            'current_password' => 'Admin@12345',
        ])->assertRedirect('/panel/login');

        $this->assertFalse($admin->fresh()->is_active);
        $this->assertGuest();

        $this->post('/panel/login', [
            'identifier' => 'owner_new',
            'password' => 'Owner@12345',
        ])->assertRedirect('/admin');
    }

    public function test_staff_attendance_time_in_out_and_admin_on_duty_view(): void
    {
        $staff = User::query()->where('role', 'staff')->firstOrFail();
        $admin = User::query()->where('role', 'admin')->firstOrFail();

        $this->actingAs($staff)
            ->get('/staff/attendance')
            ->assertOk()
            ->assertSee('8:00 AM');

        $this->actingAs($staff)
            ->post('/staff/attendance/time-in')
            ->assertSessionHas('status');

        // Duplicate time-in on same day is blocked
        $this->actingAs($staff)
            ->post('/staff/attendance/time-in')
            ->assertSessionHasErrors('attendance');

        // Admin sees staff as Currently On Duty Today
        $this->actingAs($admin)
            ->get('/admin/attendance')
            ->assertOk()
            ->assertSee('Currently On Duty Today (1)')
            ->assertSee($staff->display_name);

        // Staff times out
        $this->actingAs($staff)
            ->post('/staff/attendance/time-out')
            ->assertSessionHas('status');

        $this->actingAs($admin)
            ->get('/admin/attendance')
            ->assertOk()
            ->assertSee('Currently On Duty Today (0)');
    }
}
