<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutOrderController;
use App\Http\Controllers\PayMongoWebhookController;
use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

// Legacy .html URL redirects
Route::redirect('/index.html', '/');
Route::redirect('/login.html', '/login');
Route::redirect('/register.html', '/register');
Route::redirect('/cart.html', '/cart');
Route::redirect('/checkout.html', '/checkout');
Route::redirect('/orders.html', '/orders');
Route::redirect('/staff.html', '/staff');
Route::redirect('/admin.html', '/admin');

// Public Storefront (staff/admin redirected to their panels)
Route::middleware('storefront.only')->group(function () {
    Route::get('/', [CatalogController::class, 'index'])->name('catalog');
    Route::get('/faq', [CatalogController::class, 'faq'])->name('faq');
});

// Auth
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
Route::get('/panel/login', [AuthController::class, 'showPanelLogin'])->name('panel.login');
Route::post('/panel/login', [AuthController::class, 'panelLogin'])->middleware('throttle:10,1')->name('panel.login.submit');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('active')->name('logout');

Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:10,1')->name('password.email');
Route::post('/forgot-password/phone/request', [AuthController::class, 'requestPhonePasswordReset'])->middleware('throttle:10,1')->name('password.phone.request');
Route::post('/forgot-password/phone/reset', [AuthController::class, 'resetPasswordByPhone'])->middleware('throttle:10,1')->name('password.phone.reset');
Route::post('/forgot-password/phone/clear', [AuthController::class, 'clearPhonePasswordReset'])->name('password.phone.clear');
Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');

Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register/request-code', [AuthController::class, 'requestCode'])->name('register.request-code');
Route::post('/register/verify-code', [AuthController::class, 'verifyCode'])->name('register.verify-code');
Route::post('/register/reset', [AuthController::class, 'resetRegistrationPhone'])->name('register.reset');
Route::post('/register', [AuthController::class, 'register'])->name('register.submit');

// Customer Cart, Checkout & Orders
Route::middleware('role:customer')->group(function () {
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/items', [CartController::class, 'store'])->name('cart.items.store');
    Route::patch('/cart/items/{variantId}', [CartController::class, 'update'])->whereNumber('variantId')->name('cart.items.update');
    Route::delete('/cart/items/{variantId}', [CartController::class, 'destroy'])->whereNumber('variantId')->name('cart.items.destroy');

    Route::get('/checkout', [CheckoutOrderController::class, 'showCheckout'])->name('checkout.show');
    Route::post('/buy-now', [CheckoutOrderController::class, 'buyNow'])->name('checkout.buy-now');
    Route::post('/checkout', [CheckoutOrderController::class, 'placeOrder'])->name('checkout.place');

    Route::get('/orders', [CheckoutOrderController::class, 'orders'])->name('orders.index');
    Route::post('/orders/{order}/cancel', [CheckoutOrderController::class, 'cancelOrder'])->name('orders.cancel');
    Route::post('/orders/{order}/return-request', [CheckoutOrderController::class, 'requestReturn'])->name('orders.return-request');
    Route::post('/orders/items/{orderItem}/review', [CheckoutOrderController::class, 'storeReview'])->name('orders.items.review');

    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::patch('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile');
    Route::post('/account/email/request-code', [AccountController::class, 'requestEmailChangeCode'])->name('account.email.request-code');
    Route::post('/account/email/verify', [AccountController::class, 'verifyEmailChange'])->name('account.email.verify');
    Route::post('/account/phone/request-code', [AccountController::class, 'requestPhoneChangeCode'])->name('account.phone.request-code');
    Route::post('/account/phone/verify', [AccountController::class, 'verifyPhoneChange'])->name('account.phone.verify');
    Route::post('/account/phone/reset', [AccountController::class, 'resetPhoneChange'])->name('account.phone.reset');
    Route::patch('/account/password', [AccountController::class, 'updatePassword'])->name('account.password');
    Route::put('/account/address', [AccountController::class, 'updateAddress'])->name('account.address');
});

// Staff & Shared Order Actions (Staff + Admin)
Route::middleware('role:staff,admin')->group(function () {
    Route::get('/staff', [StaffController::class, 'orders'])->name('staff.orders');
    Route::get('/staff/stock', [StaffController::class, 'stock'])->name('staff.stock');
    Route::patch('/staff/variants/{variant}/stock', [StaffController::class, 'updateVariantStock'])->name('staff.variants.stock');
    Route::get('/staff/attendance', [StaffController::class, 'attendance'])->name('staff.attendance');
    Route::post('/staff/attendance/time-in', [StaffController::class, 'timeIn'])->name('staff.attendance.time-in');
    Route::post('/staff/attendance/time-out', [StaffController::class, 'timeOut'])->name('staff.attendance.time-out');

    Route::post('/panel/orders/{order}/status', [StaffController::class, 'updateOrderStatus'])->name('panel.orders.status');
    Route::post('/panel/orders/{order}/mark-paid', [StaffController::class, 'markPaid'])->name('panel.orders.mark-paid');
    Route::post('/panel/orders/{order}/reject-payment', [StaffController::class, 'rejectPayment'])->name('panel.orders.reject-payment');
    Route::post('/panel/orders/{order}/mark-refunded', [StaffController::class, 'markRefunded'])->name('panel.orders.mark-refunded');
    Route::post('/panel/orders/{order}/cancel', [StaffController::class, 'cancelOrder'])->name('panel.orders.cancel');
    Route::get('/panel/orders/{order}/receipt', [StaffController::class, 'receipt'])->name('panel.orders.receipt');
    Route::get('/panel/logs', [StaffController::class, 'logs'])->name('panel.logs');
    Route::get('/panel/account', [StaffController::class, 'account'])->name('panel.account');
    Route::patch('/panel/account/profile', [StaffController::class, 'updateAccountProfile'])->name('panel.account.profile');
    Route::patch('/panel/account/password', [StaffController::class, 'updateAccountPassword'])->name('panel.account.password');

    Route::get('/panel/first-setup', [StaffController::class, 'showFirstSetup'])->name('panel.first-setup');
    Route::post('/panel/first-setup/send-code', [StaffController::class, 'sendFirstSetupCode'])->name('panel.first-setup.send-code');
    Route::post('/panel/first-setup/complete', [StaffController::class, 'completeFirstSetup'])->name('panel.first-setup.complete');
    Route::post('/panel/first-setup/reset', [StaffController::class, 'resetFirstSetupEmail'])->name('panel.first-setup.reset');
});

// Admin Panel
Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/orders', [AdminController::class, 'orders'])->name('orders');

    Route::get('/categories', [AdminController::class, 'categories'])->name('categories');
    Route::post('/categories', [AdminController::class, 'storeCategory'])->name('categories.store');
    Route::patch('/categories/{category}', [AdminController::class, 'updateCategory'])->name('categories.update');
    Route::delete('/categories/{category}', [AdminController::class, 'destroyCategory'])->name('categories.destroy');

    Route::get('/products', [AdminController::class, 'products'])->name('products');
    Route::post('/products', [AdminController::class, 'storeProduct'])->name('products.store');
    Route::patch('/products/{product}', [AdminController::class, 'updateProduct'])->name('products.update');
    Route::patch('/products/{product}/active', [AdminController::class, 'toggleProductActive'])->name('products.active');
    Route::post('/products/{product}/variants', [AdminController::class, 'storeVariant'])->name('variants.store');
    Route::patch('/variants/{variant}', [AdminController::class, 'updateVariant'])->name('variants.update');
    Route::patch('/variants/{variant}/active', [AdminController::class, 'toggleVariantActive'])->name('variants.active');

    Route::get('/staff', [AdminController::class, 'staff'])->name('staff');
    Route::post('/staff', [AdminController::class, 'storeStaff'])->name('staff.store');
    Route::patch('/staff/{user}', [AdminController::class, 'updateStaff'])->name('staff.update');
    Route::patch('/staff/{user}/active', [AdminController::class, 'toggleStaffActive'])->name('staff.active');
    Route::post('/staff/transfer-admin', [AdminController::class, 'transferAdmin'])->name('staff.transfer-admin');

    Route::get('/customers', [AdminController::class, 'customers'])->name('customers');
    Route::patch('/customers/{user}/active', [AdminController::class, 'toggleCustomerActive'])->name('customers.active');
    Route::get('/attendance', [AdminController::class, 'attendance'])->name('attendance');

    Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
    Route::get('/reports/export', [AdminController::class, 'exportReportsCsv'])->name('reports.export');

    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::put('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
});

// Payment Gateway Webhooks
Route::post('/webhooks/paymongo', [PayMongoWebhookController::class, 'handle'])->name('webhooks.paymongo');
