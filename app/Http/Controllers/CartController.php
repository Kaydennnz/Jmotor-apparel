<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(): View
    {
        $cartItems = CartItem::query()
            ->with(['variant.product'])
            ->where('user_id', Auth::id())
            ->orderBy('id')
            ->get();

        $items = $cartItems->map(function (CartItem $item) {
            $unitPrice = (float) ($item->variant?->price ?? 0);
            $lineTotal = round($unitPrice * $item->quantity, 2);

            return [
                'variant_id' => $item->variant_id,
                'product_name' => $item->variant?->product?->name ?? 'Unavailable product',
                'size' => $item->variant?->size ?: 'Default size',
                'color' => $item->variant?->color ?: 'Default color',
                'unit_price' => $unitPrice,
                'quantity' => $item->quantity,
                'stock' => (int) ($item->variant?->stock ?? 0),
                'is_available' => (bool) ($item->variant?->is_active && $item->variant?->product?->is_active),
                'line_total' => $lineTotal,
            ];
        });

        $total = round((float) $items->sum('line_total'), 2);

        return view('store.cart', [
            'items' => $items,
            'total' => $total,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'variant_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $userId = Auth::id();

        DB::transaction(function () use ($validated, $userId) {
            $variant = ProductVariant::query()
                ->where('id', $validated['variant_id'])
                ->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->lockForUpdate()
                ->first();

            if (! $variant) {
                throw ValidationException::withMessages([
                    'cart' => 'Product variant not found or unavailable.',
                ]);
            }

            $existing = CartItem::query()
                ->where('user_id', $userId)
                ->where('variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $newQuantity = ($existing?->quantity ?? 0) + (int) $validated['quantity'];

            if ($newQuantity > 99) {
                throw ValidationException::withMessages([
                    'cart' => 'Cart quantity cannot exceed 99 per item.',
                ]);
            }

            if ($newQuantity > $variant->stock) {
                throw ValidationException::withMessages([
                    'cart' => 'Requested quantity exceeds available stock ('.$variant->stock.' left).',
                ]);
            }

            if ($existing) {
                $existing->update(['quantity' => $newQuantity]);
            } else {
                CartItem::query()->create([
                    'user_id' => $userId,
                    'variant_id' => $variant->id,
                    'quantity' => $newQuantity,
                ]);
            }
        });

        return back()->with('status', 'Added to your cart.');
    }

    public function update(Request $request, int $variantId): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $userId = Auth::id();

        DB::transaction(function () use ($validated, $variantId, $userId) {
            $variant = ProductVariant::query()
                ->where('id', $variantId)
                ->where('is_active', true)
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->lockForUpdate()
                ->first();

            if (! $variant) {
                throw ValidationException::withMessages([
                    'cart' => 'Product variant is no longer available.',
                ]);
            }

            $quantity = (int) $validated['quantity'];
            if ($quantity > $variant->stock) {
                throw ValidationException::withMessages([
                    'cart' => 'Requested quantity exceeds available stock ('.$variant->stock.' left).',
                ]);
            }

            $existing = CartItem::query()
                ->where('user_id', $userId)
                ->where('variant_id', $variantId)
                ->lockForUpdate()
                ->first();

            if (! $existing) {
                throw ValidationException::withMessages([
                    'cart' => 'Cart item not found.',
                ]);
            }

            $existing->update(['quantity' => $quantity]);
        });

        return redirect()->route('cart.index')->with('status', 'Cart updated.');
    }

    public function destroy(int $variantId): RedirectResponse
    {
        CartItem::query()
            ->where('user_id', Auth::id())
            ->where('variant_id', $variantId)
            ->delete();

        return redirect()->route('cart.index')->with('status', 'Item removed from cart.');
    }
}
