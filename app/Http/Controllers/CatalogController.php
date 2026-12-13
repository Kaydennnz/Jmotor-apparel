<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $categories = Category::query()->orderBy('name')->get();

        $activeCategoryId = null;
        if ($request->filled('category') && ctype_digit((string) $request->query('category'))) {
            $activeCategoryId = (int) $request->query('category');
        }

        $q = trim((string) $request->query('q', ''));
        $sort = (string) $request->query('sort', 'name_asc');
        if (! in_array($sort, ['name_asc', 'price_asc', 'price_desc'], true)) {
            $sort = 'name_asc';
        }

        $query = Product::query()
            ->with([
                'category',
                'variants' => fn ($vq) => $vq->where('is_active', true)->orderBy('size')->orderBy('color')->orderBy('id'),
            ])
            ->where('is_active', true)
            ->orderBy('name');

        if ($activeCategoryId) {
            $query->where('category_id', $activeCategoryId);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', '%'.$q.'%')
                    ->orWhere('description', 'like', '%'.$q.'%');
            });
        }

        $baseProducts = $query->get();
        $reviewsByProduct = ProductReview::query()
            ->with(['orderItem.variant', 'orderItem.order.user'])
            ->whereHas('orderItem.variant', fn ($vq) => $vq->whereIn('product_id', $baseProducts->pluck('id')))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (ProductReview $r) => $r->orderItem?->variant?->product_id);

        $products = $baseProducts->map(function (Product $product) use ($reviewsByProduct) {
            $minPrice = $product->variants->min('price');
            $product->setAttribute('from_price', $minPrice !== null ? (float) $minPrice : null);
            $product->setAttribute('total_stock', (int) $product->variants->sum('stock'));
            $reviews = $reviewsByProduct->get($product->id, collect());
            $reviewCount = $reviews->count();
            $avgRating = $reviewCount > 0 ? round((float) $reviews->avg('rating'), 1) : null;
            $product->setAttribute('review_count', $reviewCount);
            $product->setAttribute('avg_rating', $avgRating);
            $product->setRelation('reviews', $reviews);

            return $product;
        });

        if ($sort === 'price_asc') {
            $products = $products->sortBy(fn (Product $p) => $p->from_price ?? PHP_FLOAT_MAX)->values();
        } elseif ($sort === 'price_desc') {
            $products = $products->sortByDesc(fn (Product $p) => $p->from_price ?? -1)->values();
        }

        $productsPayload = $products->mapWithKeys(fn (Product $product) => [
            $product->id => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'imageUrl' => $product->image_url,
                'categoryName' => $product->category?->name ?? '',
                'avgRating' => $product->avg_rating,
                'reviewCount' => $product->review_count,
                'reviews' => $product->reviews->take(15)->map(fn ($r) => [
                    'author' => $r->orderItem?->order?->user?->display_name ?? 'Verified Rider',
                    'variant' => trim(($r->orderItem?->variant?->size ?: 'Default').' · '.($r->orderItem?->variant?->color ?: 'Default')),
                    'rating' => (int) $r->rating,
                    'tags' => $r->tags ?? [],
                    'comment' => $r->comment,
                    'imageUrl' => $r->image_path,
                    'date' => $r->created_at?->timezone('Asia/Manila')->format('M j, Y'),
                ])->values(),
                'variants' => $product->variants->map(fn ($v) => [
                    'id' => $v->id,
                    'size' => $v->size ?: 'One Size',
                    'color' => $v->color ?: 'Default',
                    'price' => (float) $v->price,
                    'stock' => (int) $v->stock,
                ])->values(),
            ],
        ]);

        return view('store.catalog', [
            'categories' => $categories,
            'products' => $products,
            'activeCategoryId' => $activeCategoryId,
            'q' => $q,
            'sort' => $sort,
            'productsPayload' => $productsPayload,
        ]);
    }

    public function faq(): View
    {
        return view('store.faq', [
            'settings' => Setting::current(),
        ]);
    }
}
