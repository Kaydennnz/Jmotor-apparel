<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StaffAttendance;
use App\Models\StockLog;
use App\Models\User;
use App\Support\PhoneHelper;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    private const ORDER_STATUSES = [
        'pending',
        'confirmed',
        'shipped',
        'out_for_delivery',
        'delivered',
        'cancelled',
    ];

    public function dashboard(): View
    {
        $settings = Setting::current();
        $threshold = (int) $settings->low_stock_threshold;

        $nowManila = Carbon::now('Asia/Manila');
        $todayStart = $nowManila->copy()->startOfDay();
        $todayEnd = $nowManila->copy()->endOfDay();
        $thirtyDaysStart = $nowManila->copy()->subDays(29)->startOfDay();

        $ordersToday = Order::query()
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->count();

        $deliveredSub = DB::table('order_status_logs')
            ->select('order_id', DB::raw('MAX(created_at) as delivered_at'))
            ->where('new_status', 'delivered')
            ->groupBy('order_id');

        $salesToday = (float) DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($join) => $join->on('dl.order_id', '=', 'o.id'))
            ->where('o.status', 'delivered')
            ->whereBetween('dl.delivered_at', [$todayStart, $todayEnd])
            ->sum('o.total_amount');

        $pendingOrders = Order::query()->where('status', 'pending')->count();
        $refundsPending = Payment::query()->where('status', 'refund_pending')->count();
        $lowStockCount = ProductVariant::query()->where('stock', '<', $threshold)->count();

        $delivered30Rows = DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($join) => $join->on('dl.order_id', '=', 'o.id'))
            ->where('o.status', 'delivered')
            ->whereBetween('dl.delivered_at', [$thirtyDaysStart, $todayEnd])
            ->select('o.total_amount', 'dl.delivered_at')
            ->get();

        $salesByDay = [];
        foreach ($delivered30Rows as $row) {
            $dayKey = Carbon::parse($row->delivered_at)->timezone('Asia/Manila')->format('Y-m-d');
            $salesByDay[$dayKey] = ($salesByDay[$dayKey] ?? 0.0) + (float) $row->total_amount;
        }

        $dailySales30 = [];
        for ($i = -29; $i <= 0; $i++) {
            $day = $nowManila->copy()->addDays($i)->format('Y-m-d');
            $dailySales30[] = [
                'date' => $day,
                'sales' => round($salesByDay[$day] ?? 0.0, 2),
            ];
        }
        $dailySales7 = array_slice($dailySales30, -7);

        $orderLogs = OrderStatusLog::query()
            ->with('changedByUser')
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (OrderStatusLog $log) => [
                'type' => 'order',
                'order_id' => $log->order_id,
                'old_status' => $log->old_status,
                'new_status' => $log->new_status,
                'reason' => $log->reason,
                'changed_by_name' => $log->changedByUser?->display_name ?? 'System',
                'created_at' => $log->created_at,
            ]);

        $stockLogs = StockLog::query()
            ->with(['changedByUser', 'variant.product'])
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(fn (StockLog $log) => [
                'type' => 'stock',
                'product_name' => $log->variant?->product?->name ?? 'Product',
                'size' => $log->variant?->size,
                'color' => $log->variant?->color,
                'old_stock' => $log->old_stock,
                'new_stock' => $log->new_stock,
                'reason' => $log->reason,
                'changed_by_name' => $log->changedByUser?->display_name ?? 'System',
                'created_at' => $log->created_at,
            ]);

        $activityFeed = $orderLogs
            ->concat($stockLogs)
            ->sortByDesc(fn (array $item) => $item['created_at']?->getTimestamp() ?? 0)
            ->take(10)
            ->values();

        $lowStockVariants = ProductVariant::query()
            ->with('product')
            ->where('stock', '<', $threshold)
            ->orderBy('stock')
            ->orderBy('id')
            ->limit(10)
            ->get();

        $recentOrders = Order::query()
            ->with(['user', 'latestPayment'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return view('admin.dashboard', [
            'threshold' => $threshold,
            'cards' => [
                'salesToday' => $salesToday,
                'ordersToday' => $ordersToday,
                'pendingOrders' => $pendingOrders,
                'refundsPending' => $refundsPending,
                'lowStockCount' => $lowStockCount,
            ],
            'dailySales7' => $dailySales7,
            'dailySales30' => $dailySales30,
            'activityFeed' => $activityFeed,
            'lowStockVariants' => $lowStockVariants,
            'recentOrders' => $recentOrders,
        ]);
    }

    public function orders(Request $request, StaffController $staffController): View
    {
        return $staffController->renderOrdersView($request, 'admin');
    }

    public function products(Request $request): View
    {
        $categories = Category::query()->orderBy('name')->get();
        $q = trim((string) $request->query('q', ''));
        $statusFilter = (string) $request->query('status', 'active');
        if (! in_array($statusFilter, ['active', 'archived', 'all'], true)) {
            $statusFilter = 'active';
        }
        $categoryId = $request->filled('category') && ctype_digit((string) $request->query('category'))
            ? (int) $request->query('category')
            : null;

        $query = Product::query()
            ->with(['category', 'variants' => fn ($v) => $v->orderBy('id')])
            ->orderBy('id');

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'archived') {
            $query->where('is_active', false);
        }
        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }
        if ($q !== '') {
            $query->where('name', 'like', '%'.$q.'%');
        }

        $products = $query->paginate(10)->withQueryString();

        return view('admin.products', [
            'products' => $products,
            'categories' => $categories,
            'q' => $q,
            'categoryId' => $categoryId,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.size' => ['nullable', 'string', 'max:30'],
            'variants.*.color' => ['nullable', 'string', 'max:50'],
            'variants.*.price' => ['required', 'numeric', 'min:1'],
            'variants.*.stock' => ['required', 'integer', 'min:0'],
        ]);

        $imageUrl = $this->resolveProductImage($request, $validated['image_url'] ?? null);

        try {
            DB::transaction(function () use ($validated, $imageUrl) {
                $product = Product::query()->create([
                    'category_id' => (int) $validated['category_id'],
                    'name' => trim($validated['name']),
                    'description' => isset($validated['description']) && trim($validated['description']) !== ''
                        ? trim($validated['description'])
                        : null,
                    'image_url' => $imageUrl,
                    'is_active' => true,
                ]);

                foreach ($validated['variants'] as $variant) {
                    ProductVariant::query()->create([
                        'product_id' => $product->id,
                        'sku' => 'ADM-'.$product->id.'-'.Str::lower(Str::random(16)),
                        'size' => isset($variant['size']) && trim((string) $variant['size']) !== '' ? trim((string) $variant['size']) : null,
                        'color' => isset($variant['color']) && trim((string) $variant['color']) !== '' ? trim((string) $variant['color']) : null,
                        'price' => $variant['price'],
                        'stock' => (int) $variant['stock'],
                        'is_active' => true,
                    ]);
                }
            });
        } catch (QueryException $e) {
            return back()->withInput()->withErrors([
                'product' => 'A variant with the same size and color already exists on this product.',
            ]);
        }

        return redirect()->route('admin.products')->with('status', 'Product created.');
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $imageUrl = $product->image_url;
        if ($request->hasFile('image')) {
            $imageUrl = $this->resolveProductImage($request, null);
        } elseif ($request->filled('image_url')) {
            $imageUrl = trim((string) $validated['image_url']);
        }

        $product->update([
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) && trim($validated['description']) !== ''
                ? trim($validated['description'])
                : null,
            'category_id' => (int) $validated['category_id'],
            'image_url' => $imageUrl,
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditLog::record(Auth::id(), 'product.updated', 'Product', $product->id, "Updated product {$product->name}", $request->ip());

        return back()->with('status', 'Product updated.');
    }

    public function categories(): View
    {
        $categories = Category::query()
            ->withCount('products')
            ->orderBy('name')
            ->get();

        return view('admin.categories', [
            'categories' => $categories,
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
        ]);

        $cat = Category::query()->create(['name' => trim($validated['name'])]);
        AuditLog::record(Auth::id(), 'category.created', 'Category', $cat->id, "Created category {$cat->name}", $request->ip());

        return redirect()->route('admin.categories')->with('status', 'Category created.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name,'.$category->id],
        ]);

        $category->update(['name' => trim($validated['name'])]);
        AuditLog::record(Auth::id(), 'category.updated', 'Category', $category->id, "Renamed category to {$category->name}", $request->ip());

        return redirect()->route('admin.categories')->with('status', 'Category updated.');
    }

    public function destroyCategory(Request $request, Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            return redirect()->route('admin.categories')->withErrors([
                'category' => 'Cannot delete a category that still has products.',
            ]);
        }

        $catName = $category->name;
        $catId = $category->id;
        $category->delete();
        AuditLog::record(Auth::id(), 'category.deleted', 'Category', $catId, "Deleted category {$catName}", $request->ip());

        return redirect()->route('admin.categories')->with('status', 'Category deleted.');
    }

    public function storeVariant(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'size' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:1'],
            'stock' => ['required', 'integer', 'min:0'],
        ]);

        try {
            ProductVariant::query()->create([
                'product_id' => $product->id,
                'sku' => 'ADM-'.$product->id.'-'.Str::lower(Str::random(16)),
                'size' => isset($validated['size']) && trim((string) $validated['size']) !== '' ? trim((string) $validated['size']) : null,
                'color' => isset($validated['color']) && trim((string) $validated['color']) !== '' ? trim((string) $validated['color']) : null,
                'price' => $validated['price'],
                'stock' => (int) $validated['stock'],
                'is_active' => true,
            ]);
        } catch (QueryException $e) {
            return back()->withInput()->withErrors([
                'variant' => 'A variant with the same size and color already exists for this product.',
            ]);
        }

        return back()->with('status', 'Variant added to '.$product->name.'.');
    }

    public function updateVariant(Request $request, ProductVariant $variant): RedirectResponse
    {
        $validated = $request->validate([
            'size' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:1'],
            'stock' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $userId = Auth::id();

        try {
            DB::transaction(function () use ($variant, $validated, $userId) {
                $locked = ProductVariant::query()->where('id', $variant->id)->lockForUpdate()->firstOrFail();
                $oldStock = (int) $locked->stock;
                $newStock = (int) $validated['stock'];
                $stockChanged = $newStock !== $oldStock;
                $reason = trim((string) ($validated['reason'] ?? ''));

                if ($stockChanged && $reason === '') {
                    throw ValidationException::withMessages([
                        'reason' => 'A stock change reason is required whenever stock is modified.',
                    ]);
                }

                $locked->update([
                    'size' => isset($validated['size']) && trim((string) $validated['size']) !== '' ? trim((string) $validated['size']) : null,
                    'color' => isset($validated['color']) && trim((string) $validated['color']) !== '' ? trim((string) $validated['color']) : null,
                    'price' => $validated['price'],
                    'stock' => $newStock,
                ]);

                if ($stockChanged) {
                    StockLog::query()->create([
                        'variant_id' => $locked->id,
                        'changed_by' => $userId,
                        'old_stock' => $oldStock,
                        'new_stock' => $newStock,
                        'reason' => $reason,
                        'created_at' => now(),
                    ]);
                }
            });
        } catch (QueryException $e) {
            return back()->withErrors([
                'variant' => 'A variant with the same size and color already exists for this product.',
            ]);
        }

        return back()->with('status', 'Variant #'.$variant->id.' updated.');
    }

    public function toggleVariantActive(Request $request, ProductVariant $variant): RedirectResponse
    {
        $nextActive = $request->boolean('active');
        $variant->update(['is_active' => $nextActive]);
        AuditLog::record(Auth::id(), 'variant.toggled', 'ProductVariant', $variant->id, ($nextActive ? 'Reactivated' : 'Deactivated')." variant {$variant->sku}", $request->ip());

        return back()->with('status', $nextActive ? 'Variant reactivated.' : 'Variant deactivated.');
    }

    public function toggleProductActive(Request $request, Product $product): RedirectResponse
    {
        $nextActive = $request->boolean('active');
        $product->update(['is_active' => $nextActive]);
        AuditLog::record(Auth::id(), 'product.toggled', 'Product', $product->id, ($nextActive ? 'Restored' : 'Archived')." product {$product->name}", $request->ip());

        return back()->with('status', $nextActive ? 'Product restored to catalog.' : 'Product moved to archive.');
    }

    public function staff(Request $request): View
    {
        $statusFilter = (string) $request->query('status', 'active');
        if (! in_array($statusFilter, ['active', 'archived', 'all'], true)) {
            $statusFilter = 'active';
        }

        $query = User::query()
            ->where('role', 'staff')
            ->orderBy('display_name')
            ->orderBy('id');

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'archived') {
            $query->where('is_active', false);
        }

        $staff = $query->get();

        $admins = User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->orderBy('display_name')
            ->get();

        $activeStaff = User::query()
            ->where('role', 'staff')
            ->where('is_active', true)
            ->orderBy('display_name')
            ->get();

        return view('admin.staff', [
            'staff' => $staff,
            'statusFilter' => $statusFilter,
            'admins' => $admins,
            'activeStaff' => $activeStaff,
        ]);
    }

    public function storeStaff(Request $request): RedirectResponse
    {
        if ($request->filled('phone')) {
            $request->merge(['phone' => PhoneHelper::normalize((string) $request->input('phone'))]);
        }

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'username' => ['required_without:phone', 'nullable', 'string', 'regex:/^[a-zA-Z0-9_.-]{3,50}$/', 'unique:users,username'],
            'phone' => ['nullable', 'string', 'regex:/^09\d{9}$/', 'unique:users,phone'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'shift_start' => ['nullable', 'date_format:H:i'],
            'shift_end' => ['nullable', 'date_format:H:i'],
        ], [
            'username.regex' => 'Username must be 3–50 characters (letters, numbers, _, ., -).',
            'phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
            'phone.unique' => 'Phone number is already registered.',
        ]);

        $email = isset($validated['email']) && trim($validated['email']) !== ''
            ? strtolower(trim($validated['email']))
            : null;
        $username = isset($validated['username']) && trim($validated['username']) !== ''
            ? trim($validated['username'])
            : null;

        User::query()->create([
            'username' => $username,
            'phone' => ($validated['phone'] ?? null) ?: null,
            'email' => $email,
            'password_hash' => $validated['password'],
            'display_name' => trim($validated['display_name']),
            'role' => 'staff',
            'phone_verified' => ! empty($validated['phone']),
            'is_active' => true,
            'must_change_password' => true,
            'shift_start' => ! empty($validated['shift_start']) ? $validated['shift_start'].':00' : '08:00:00',
            'shift_end' => ! empty($validated['shift_end']) ? $validated['shift_end'].':00' : '17:00:00',
        ]);

        return redirect()->route('admin.staff')->with('status', 'Staff account created.');
    }

    public function updateStaff(Request $request, User $user): RedirectResponse
    {
        if ($user->role !== 'staff') {
            abort(404);
        }

        if ($request->filled('phone')) {
            $request->merge(['phone' => PhoneHelper::normalize((string) $request->input('phone'))]);
        }

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'username' => ['required_without:phone', 'nullable', 'string', 'regex:/^[a-zA-Z0-9_.-]{3,50}$/', 'unique:users,username,'.$user->id],
            'phone' => ['nullable', 'string', 'regex:/^09\d{9}$/', 'unique:users,phone,'.$user->id],
            'email' => ['nullable', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['nullable', 'string', 'min:8'],
            'shift_start' => ['nullable', 'date_format:H:i'],
            'shift_end' => ['nullable', 'date_format:H:i'],
        ], [
            'username.regex' => 'Username must be 3–50 characters (letters, numbers, _, ., -).',
            'phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
            'phone.unique' => 'Phone number is already registered.',
        ]);

        $email = isset($validated['email']) && trim($validated['email']) !== ''
            ? strtolower(trim($validated['email']))
            : null;
        $username = isset($validated['username']) && trim($validated['username']) !== ''
            ? trim($validated['username'])
            : null;

        $updates = [
            'display_name' => trim($validated['display_name']),
            'username' => $username,
            'phone' => ($validated['phone'] ?? null) ?: null,
            'email' => $email,
            'shift_start' => ! empty($validated['shift_start']) ? $validated['shift_start'].':00' : ($user->shift_start ?: '08:00:00'),
            'shift_end' => ! empty($validated['shift_end']) ? $validated['shift_end'].':00' : ($user->shift_end ?: '17:00:00'),
        ];
        if ($updates['display_name'] !== $user->display_name) {
            $updates['first_name'] = null;
            $updates['middle_name'] = null;
            $updates['last_name'] = null;
        }
        if (! empty($validated['password'])) {
            $updates['password_hash'] = $validated['password'];
            $updates['must_change_password'] = true;
        }

        $user->update($updates);

        return redirect()->route('admin.staff')->with('status', 'Staff account updated.');
    }

    public function transferAdmin(Request $request): RedirectResponse
    {
        $currentAdmin = Auth::user();
        $mode = $request->input('mode') === 'promote' ? 'promote' : 'create';
        $transferAction = $request->input('transfer_action') === 'deactivate_self' ? 'deactivate_self' : 'coadmin';

        $rules = [
            'current_password' => ['required', 'string'],
            'mode' => ['required', 'in:promote,create'],
            'transfer_action' => ['required', 'in:coadmin,deactivate_self'],
        ];

        if ($mode === 'promote') {
            $rules['staff_id'] = ['required', 'integer', 'exists:users,id'];
        } else {
            $rules['display_name'] = ['required', 'string', 'max:100'];
            $rules['username'] = ['required', 'string', 'regex:/^[a-zA-Z0-9_.-]{3,50}$/', 'unique:users,username'];
            $rules['email'] = ['nullable', 'string', 'email', 'max:255', 'unique:users,email'];
            $rules['password'] = ['required', 'string', 'min:8'];
        }

        $validated = $request->validate($rules);

        if (! $currentAdmin->password_hash || ! Hash::check($validated['current_password'], $currentAdmin->password_hash)) {
            return back()->withErrors(['current_password' => 'Your current admin password is incorrect.']);
        }

        DB::transaction(function () use ($mode, $transferAction, $validated, $currentAdmin) {
            if ($mode === 'promote') {
                $target = User::query()
                    ->where('id', $validated['staff_id'])
                    ->where('role', 'staff')
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $target) {
                    throw ValidationException::withMessages([
                        'staff_id' => 'Selected staff account must be active.',
                    ]);
                }

                $target->update(['role' => 'admin']);
            } else {
                $email = isset($validated['email']) && trim($validated['email']) !== ''
                    ? strtolower(trim($validated['email']))
                    : null;

                User::query()->create([
                    'username' => trim($validated['username']),
                    'email' => $email,
                    'password_hash' => $validated['password'],
                    'display_name' => trim($validated['display_name']),
                    'role' => 'admin',
                    'phone_verified' => false,
                    'is_active' => true,
                ]);
            }

            if ($transferAction === 'deactivate_self') {
                User::query()->where('id', $currentAdmin->id)->update(['is_active' => false]);
            }
        });

        if ($transferAction === 'deactivate_self') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('panel.login')
                ->with('status', 'Admin ownership transferred and your old admin account has been deactivated.');
        }

        return redirect()->route('admin.staff')->with('status', 'Co-admin access granted.');
    }

    public function toggleStaffActive(Request $request, User $user): RedirectResponse
    {
        $nextActive = $request->boolean('active');

        if ($user->id === Auth::id() && ! $nextActive) {
            return back()->withErrors(['staff' => 'You cannot deactivate your own account.']);
        }

        DB::transaction(function () use ($user, $nextActive) {
            $locked = User::query()->where('id', $user->id)->lockForUpdate()->firstOrFail();

            if ($locked->role === 'admin' && ! $nextActive) {
                $otherAdmins = User::query()
                    ->where('role', 'admin')
                    ->where('is_active', true)
                    ->where('id', '!=', $locked->id)
                    ->count();

                if ($otherAdmins < 1) {
                    throw ValidationException::withMessages([
                        'staff' => 'At least one active admin must remain.',
                    ]);
                }
            }

            $locked->update(['is_active' => $nextActive]);
        });

        return back()->with('status', $nextActive ? 'Staff account reactivated.' : 'Staff account deactivated.');
    }

    public function attendance(Request $request): View
    {
        $nowManila = Carbon::now('Asia/Manila');
        $today = $nowManila->toDateString();

        $onDutyToday = StaffAttendance::query()
            ->with('user')
            ->whereDate('work_date', $today)
            ->whereNull('time_out')
            ->orderBy('time_in')
            ->get();

        $staffFilter = $request->filled('staff_id') && ctype_digit((string) $request->query('staff_id'))
            ? (int) $request->query('staff_id')
            : null;
        $dateFilter = trim((string) $request->query('date', ''));

        $historyQuery = StaffAttendance::query()
            ->with('user')
            ->orderByDesc('work_date')
            ->orderByDesc('time_in');

        if ($staffFilter) {
            $historyQuery->where('user_id', $staffFilter);
        }
        if ($dateFilter !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
            $historyQuery->whereDate('work_date', $dateFilter);
        }

        $history = $historyQuery->paginate(15)->withQueryString();
        $staffList = User::query()->where('role', 'staff')->orderBy('display_name')->get();

        return view('admin.attendance', [
            'nowManila' => $nowManila,
            'onDutyToday' => $onDutyToday,
            'history' => $history,
            'staffList' => $staffList,
            'staffFilter' => $staffFilter,
            'dateFilter' => $dateFilter,
        ]);
    }

    public function customers(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $statusFilter = (string) $request->query('status', 'active');
        if (! in_array($statusFilter, ['active', 'archived', 'all'], true)) {
            $statusFilter = 'active';
        }

        $query = User::query()
            ->where('role', 'customer')
            ->withCount('orders')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'archived') {
            $query->where('is_active', false);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('display_name', 'like', '%'.$q.'%')
                    ->orWhere('phone', 'like', '%'.$q.'%')
                    ->orWhere('email', 'like', '%'.$q.'%');
            });
        }

        $customers = $query->paginate(12)->withQueryString();

        return view('admin.customers', [
            'customers' => $customers,
            'q' => $q,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function toggleCustomerActive(Request $request, User $user): RedirectResponse
    {
        if ($user->role !== 'customer') {
            abort(404);
        }

        $nextActive = $request->boolean('is_active');
        $user->update(['is_active' => $nextActive]);
        AuditLog::record(Auth::id(), 'customer.toggled', 'User', $user->id, ($nextActive ? 'Reactivated' : 'Deactivated')." customer {$user->display_name}", $request->ip());

        return back()->with('status', $nextActive ? 'Customer account reactivated.' : 'Customer account deactivated.');
    }

    public function reports(Request $request): View
    {
        [$range, $startDate, $endDate, $bounds] = $this->resolveReportBounds($request);

        $deliveredSub = DB::table('order_status_logs')
            ->select('order_id', DB::raw('MAX(created_at) as delivered_at'))
            ->where('new_status', 'delivered')
            ->groupBy('order_id');

        $applyDeliveredBounds = function ($query) use ($bounds) {
            $query->where('o.status', 'delivered');
            if ($bounds) {
                $query->whereBetween('dl.delivered_at', $bounds);
            }
        };

        $totalsQuery = DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($j) => $j->on('dl.order_id', '=', 'o.id'))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id');
        $applyDeliveredBounds($totalsQuery);
        $totals = $totalsQuery->selectRaw('
            COUNT(DISTINCT o.id) as delivered_orders,
            COALESCE(SUM(oi.quantity), 0) as total_units,
            COALESCE(SUM(oi.quantity * oi.unit_price), 0) as total_sales
        ')->first();

        $countsQuery = DB::table('orders');
        if ($bounds) {
            $countsQuery->whereBetween('created_at', $bounds);
        }
        $rawCounts = $countsQuery
            ->select('status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $orderCounts = collect(self::ORDER_STATUSES)->map(fn (string $st) => [
            'status' => $st,
            'count' => (int) ($rawCounts[$st] ?? 0),
        ]);

        $byCategoryQuery = DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($j) => $j->on('dl.order_id', '=', 'o.id'))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->join('product_variants as pv', 'pv.id', '=', 'oi.variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id');
        $applyDeliveredBounds($byCategoryQuery);
        $byCategory = $byCategoryQuery
            ->groupBy('c.id', 'c.name')
            ->selectRaw('c.id, c.name, COALESCE(SUM(oi.quantity), 0) as units_sold, COALESCE(SUM(oi.quantity * oi.unit_price), 0) as revenue')
            ->orderByDesc('revenue')
            ->orderBy('c.name')
            ->get();

        $latestPaySub = DB::table('payments as pm1')
            ->select('pm1.order_id', 'pm1.method')
            ->whereRaw('pm1.id = (SELECT MAX(pm2.id) FROM payments as pm2 WHERE pm2.order_id = pm1.order_id)');

        $byPaymentQuery = DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($j) => $j->on('dl.order_id', '=', 'o.id'))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->leftJoinSub($latestPaySub, 'lp', fn ($j) => $j->on('lp.order_id', '=', 'o.id'));
        $applyDeliveredBounds($byPaymentQuery);
        $byPaymentMethod = $byPaymentQuery
            ->groupBy(DB::raw("COALESCE(lp.method, 'unknown')"))
            ->selectRaw("COALESCE(lp.method, 'unknown') as method, COUNT(DISTINCT o.id) as order_count, COALESCE(SUM(oi.quantity * oi.unit_price), 0) as revenue")
            ->orderByDesc('revenue')
            ->get();

        $byProductQuery = DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($j) => $j->on('dl.order_id', '=', 'o.id'))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->join('product_variants as pv', 'pv.id', '=', 'oi.variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id');
        $applyDeliveredBounds($byProductQuery);
        $byProduct = $byProductQuery
            ->groupBy('p.id', 'p.name', 'c.name')
            ->selectRaw('p.id, p.name as product_name, c.name as category_name, COALESCE(SUM(oi.quantity), 0) as units_sold, COALESCE(SUM(oi.quantity * oi.unit_price), 0) as revenue')
            ->orderByDesc('revenue')
            ->orderByDesc('units_sold')
            ->orderBy('p.name')
            ->paginate(10, ['*'], 'product_page')
            ->withQueryString();

        $byVariantQuery = DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($j) => $j->on('dl.order_id', '=', 'o.id'))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->join('product_variants as pv', 'pv.id', '=', 'oi.variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id');
        $applyDeliveredBounds($byVariantQuery);
        $byVariant = $byVariantQuery
            ->groupBy('pv.id', 'p.id', 'p.name', 'pv.size', 'pv.color', 'c.name')
            ->selectRaw('pv.id as variant_id, p.name as product_name, pv.size, pv.color, c.name as category_name, COALESCE(SUM(oi.quantity), 0) as units_sold, COALESCE(SUM(oi.quantity * oi.unit_price), 0) as revenue')
            ->orderByDesc('revenue')
            ->orderByDesc('units_sold')
            ->orderBy('p.name')
            ->orderBy('pv.id')
            ->paginate(10, ['*'], 'variant_page')
            ->withQueryString();

        $cancelledQuery = DB::table('orders')->where('status', 'cancelled');
        if ($bounds) {
            $cancelledQuery->whereBetween('created_at', $bounds);
        }
        $cancelledSummary = $cancelledQuery->selectRaw('
            COUNT(*) as cancelled_count,
            COALESCE(SUM(total_amount), 0) as cancelled_amount
        ')->first();

        $refundQuery = DB::table('payments as pm')
            ->whereIn('pm.status', ['refund_pending', 'refunded']);
        if ($bounds) {
            $refundQuery->whereBetween('pm.updated_at', $bounds);
        }
        $refundSummary = $refundQuery->selectRaw("
            COALESCE(SUM(CASE WHEN pm.status = 'refund_pending' THEN 1 ELSE 0 END), 0) as pending_count,
            COALESCE(SUM(CASE WHEN pm.status = 'refund_pending' THEN pm.amount ELSE 0 END), 0) as pending_amount,
            COALESCE(SUM(CASE WHEN pm.status = 'refunded' THEN 1 ELSE 0 END), 0) as refunded_count,
            COALESCE(SUM(CASE WHEN pm.status = 'refunded' THEN pm.amount ELSE 0 END), 0) as refunded_amount
        ")->first();

        $threshold = (int) Setting::current()->low_stock_threshold;
        $lowStockVariants = ProductVariant::query()
            ->with('product.category')
            ->where('is_active', true)
            ->where('stock', '<=', $threshold)
            ->orderBy('stock')
            ->orderBy('id')
            ->limit(25)
            ->get();

        return view('admin.reports', [
            'range' => $range,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'totalSales' => (float) ($totals->total_sales ?? 0),
            'totalUnits' => (int) ($totals->total_units ?? 0),
            'deliveredOrderCount' => (int) ($totals->delivered_orders ?? 0),
            'cancelledCount' => (int) ($cancelledSummary->cancelled_count ?? 0),
            'cancelledAmount' => (float) ($cancelledSummary->cancelled_amount ?? 0),
            'refundPendingCount' => (int) ($refundSummary->pending_count ?? 0),
            'refundPendingAmount' => (float) ($refundSummary->pending_amount ?? 0),
            'refundedCount' => (int) ($refundSummary->refunded_count ?? 0),
            'refundedAmount' => (float) ($refundSummary->refunded_amount ?? 0),
            'lowStockThreshold' => $threshold,
            'lowStockVariants' => $lowStockVariants,
            'orderCounts' => $orderCounts,
            'byCategory' => $byCategory,
            'byPaymentMethod' => $byPaymentMethod,
            'byProduct' => $byProduct,
            'byVariant' => $byVariant,
        ]);
    }

    public function exportReportsCsv(Request $request): StreamedResponse
    {
        [$range, , , $bounds] = $this->resolveReportBounds($request);

        $deliveredSub = DB::table('order_status_logs')
            ->select('order_id', DB::raw('MAX(created_at) as delivered_at'))
            ->where('new_status', 'delivered')
            ->groupBy('order_id');

        $query = DB::table('orders as o')
            ->joinSub($deliveredSub, 'dl', fn ($j) => $j->on('dl.order_id', '=', 'o.id'))
            ->join('order_items as oi', 'oi.order_id', '=', 'o.id')
            ->join('product_variants as pv', 'pv.id', '=', 'oi.variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('o.status', 'delivered');

        if ($bounds) {
            $query->whereBetween('dl.delivered_at', $bounds);
        }

        $rows = $query
            ->groupBy('pv.id', 'p.name', 'pv.size', 'pv.color', 'c.name')
            ->selectRaw('p.name as product_name, pv.size, pv.color, c.name as category_name, COALESCE(SUM(oi.quantity), 0) as units_sold, COALESCE(SUM(oi.quantity * oi.unit_price), 0) as revenue')
            ->orderByDesc('revenue')
            ->orderByDesc('units_sold')
            ->orderBy('p.name')
            ->orderBy('pv.id')
            ->get();

        $filename = "jmotor-sales-report-{$range}.csv";

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Rank', 'Product', 'Variant', 'Category', 'Units Sold', 'Revenue']);

            foreach ($rows as $idx => $row) {
                $variantLabel = ($row->size ?: 'Default size').' / '.($row->color ?: 'Default color');
                fputcsv($out, [
                    $idx + 1,
                    $this->safeCsvCell($row->product_name),
                    $this->safeCsvCell($variantLabel),
                    $this->safeCsvCell($row->category_name),
                    (int) $row->units_sold,
                    number_format((float) $row->revenue, 2, '.', ''),
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=utf-8',
        ]);
    }

    public function settings(): View
    {
        return view('admin.settings', [
            'settings' => Setting::current(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $request->merge([
            'contact_phone' => PhoneHelper::normalize((string) $request->input('contact_phone', '')),
            'gcash_number' => PhoneHelper::normalize((string) $request->input('gcash_number', '')),
        ]);

        $validated = $request->validate([
            'shop_name' => ['required', 'string', 'max:150'],
            'contact_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'address' => ['required', 'string', 'max:255'],
            'gcash_name' => ['required', 'string', 'max:100'],
            'gcash_number' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'gcash_qr_image' => ['nullable', 'image', 'max:3072'],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [
            'contact_phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
            'gcash_number.regex' => 'Enter a valid Philippine GCash mobile number (+63 9XXXXXXXXX).',
        ]);

        $codEnabled = $request->boolean('payment_cod_enabled');
        $gcashEnabled = $request->boolean('payment_gcash_enabled');
        $cardEnabled = $request->boolean('payment_card_enabled');

        if (! $codEnabled && ! $gcashEnabled && ! $cardEnabled) {
            return back()
                ->withInput()
                ->withErrors(['payment_cod_enabled' => 'At least one payment method must remain enabled.']);
        }

        $settings = Setting::current();
        $newGcashName = trim($validated['gcash_name']);
        $newGcashNumber = trim($validated['gcash_number']);
        $qrUploading = $request->hasFile('gcash_qr_image');
        $qrRemoving = $request->boolean('remove_gcash_qr') && $settings->gcash_qr_image !== null;
        $gcashChanged = $newGcashName !== $settings->gcash_name
            || $newGcashNumber !== $settings->gcash_number
            || $qrUploading
            || $qrRemoving;

        if ($gcashChanged) {
            $currentAdmin = Auth::user();
            $currentPassword = (string) $request->input('current_password', '');
            if ($currentPassword === '' || ! $currentAdmin?->password_hash || ! Hash::check($currentPassword, $currentAdmin->password_hash)) {
                return back()
                    ->withInput()
                    ->withErrors(['current_password' => 'Enter your current admin password to change GCash account details.']);
            }
        }

        $gcashQrPath = $settings->gcash_qr_image;
        if ($qrRemoving) {
            $gcashQrPath = null;
        }
        if ($qrUploading) {
            $dir = public_path('images/settings');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $file = $request->file('gcash_qr_image');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $filename = 'gcash-qr-'.Str::lower(Str::random(10)).'.'.$ext;
            $file->move($dir, $filename);
            $gcashQrPath = '/images/settings/'.$filename;
        }

        Setting::query()->updateOrCreate(
            ['id' => 1],
            [
                'shop_name' => trim($validated['shop_name']),
                'contact_phone' => trim($validated['contact_phone']),
                'address' => trim($validated['address']),
                'gcash_name' => $newGcashName,
                'gcash_number' => $newGcashNumber,
                'gcash_qr_image' => $gcashQrPath,
                'low_stock_threshold' => (int) $validated['low_stock_threshold'],
                'payment_cod_enabled' => $codEnabled,
                'payment_gcash_enabled' => $gcashEnabled,
                'payment_card_enabled' => $cardEnabled,
            ]
        );

        AuditLog::record(Auth::id(), 'settings.updated', 'Setting', 1, 'Updated shop and payment settings', $request->ip());

        return redirect()->route('admin.settings')->with('status', 'Shop settings updated.');
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string, 3: ?array{0: Carbon, 1: Carbon}}
     */
    private function resolveReportBounds(Request $request): array
    {
        $range = (string) $request->query('range', 'all');
        if (! in_array($range, ['all', 'today', '7d', '30d', 'custom'], true)) {
            $range = 'all';
        }

        $nowManila = Carbon::now('Asia/Manila');
        $startDate = null;
        $endDate = null;
        $bounds = null;

        if ($range === 'today') {
            $bounds = [$nowManila->copy()->startOfDay(), $nowManila->copy()->endOfDay()];
        } elseif ($range === '7d') {
            $bounds = [$nowManila->copy()->subDays(6)->startOfDay(), $nowManila->copy()->endOfDay()];
        } elseif ($range === '30d') {
            $bounds = [$nowManila->copy()->subDays(29)->startOfDay(), $nowManila->copy()->endOfDay()];
        } elseif ($range === 'custom') {
            $validated = $request->validate([
                'start_date' => ['required', 'date_format:Y-m-d'],
                'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            ]);
            $startDate = $validated['start_date'];
            $endDate = $validated['end_date'];
            $bounds = [
                Carbon::createFromFormat('Y-m-d', $startDate, 'Asia/Manila')->startOfDay(),
                Carbon::createFromFormat('Y-m-d', $endDate, 'Asia/Manila')->endOfDay(),
            ];
        }

        return [$range, $startDate, $endDate, $bounds];
    }

    private function safeCsvCell(string $value): string
    {
        if (preg_match('/^[=+\-@]/', $value)) {
            return "'".$value;
        }

        return $value;
    }

    private function resolveProductImage(Request $request, ?string $fallbackUrl): ?string
    {
        if ($request->hasFile('image')) {
            $dir = public_path('images/products');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $file = $request->file('image');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $filename = 'prod-'.Str::lower(Str::random(12)).'.'.$ext;
            $file->move($dir, $filename);

            return '/images/products/'.$filename;
        }

        $trimmed = trim((string) $fallbackUrl);

        return $trimmed !== '' ? $trimmed : null;
    }
}
