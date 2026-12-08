<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'display_name' => 'Rider M. Juan',
            'role' => 'customer',
        ]);
    }

    public function test_role_redirects_and_inactive_user_lockout(): void
    {
        $this->post('/login', [
            'phone' => '09000000001',
            'password' => 'Admin@12345',
        ])->assertRedirect('/admin');

        // Admin visiting customer storefront is redirected to /admin
        $this->get('/')->assertRedirect('/admin');

        $this->post('/logout')->assertRedirect('/login');

        $staff = User::query()->where('phone', '09000000002')->firstOrFail();
        $staff->update(['is_active' => false]);

        $this->post('/login', [
            'phone' => '09000000002',
            'password' => 'Staff@12345',
        ])->assertSessionHasErrors('phone');
        $this->assertGuest();
    }

    public function test_customer_cart_checkout_and_cancellation_restore_stock_and_flag_refund(): void
    {
        $customer = User::factory()->create();
        $variant = ProductVariant::query()->firstOrFail();
        $initialStock = $variant->stock;

        $this->actingAs($customer)
            ->post('/cart/items', [
                'variant_id' => $variant->id,
                'quantity' => 2,
            ])
            ->assertRedirect();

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

        // Packing before GCash verification must fail
        $this->actingAs($staff)
            ->post("/panel/orders/{$order->id}/status", ['status' => 'packed'])
            ->assertSessionHasErrors('order');

        // Verify GCash payment, then pack -> ship -> deliver
        $this->actingAs($staff)
            ->post("/panel/orders/{$order->id}/mark-paid")
            ->assertSessionHasNoErrors();

        foreach (['packed', 'shipped', 'delivered'] as $next) {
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

        $this->actingAs($staff)
            ->get("/panel/orders/{$order->id}/receipt")
            ->assertOk()
            ->assertSee('Packing Slip')
            ->assertSee('Slip Buyer');
    }

    public function test_customer_account_settings_and_sidebar_render(): void
    {
        $customer = User::factory()->create([
            'display_name' => 'Old Name',
        ]);

        $this->actingAs($customer)
            ->get('/')
            ->assertOk()
            ->assertSee('customer-drawer')
            ->assertSee('Account Settings');

        $this->actingAs($customer)
            ->get('/account')
            ->assertOk()
            ->assertSee('Account Settings');

        $this->actingAs($customer)
            ->patch('/account/profile', ['display_name' => 'New Rider Name'])
            ->assertRedirect('/account');
        $this->assertSame('New Rider Name', $customer->fresh()->display_name);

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

        $this->actingAs($customer)
            ->get('/checkout?buy_now=1')
            ->assertOk()
            ->assertSee('Province / Metro Area');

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
}
