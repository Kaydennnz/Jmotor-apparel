<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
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

        $query = Product::query()
            ->with([
                'category',
                'variants' => fn ($q) => $q->where('is_active', true)->orderBy('size')->orderBy('color')->orderBy('id'),
            ])
            ->where('is_active', true)
            ->orderBy('name');

        if ($activeCategoryId) {
            $query->where('category_id', $activeCategoryId);
        }

        $products = $query->get()->map(function (Product $product) {
            $minPrice = $product->variants->min('price');
            $product->setAttribute('from_price', $minPrice !== null ? (float) $minPrice : null);

            return $product;
        });

        $productsPayload = $products->mapWithKeys(fn (Product $product) => [
            $product->id => [
                'id' => $product->id,
                'name' => $product->name,
                'description' => $product->description,
                'categoryName' => $product->category?->name ?? '',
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
            'productsPayload' => $productsPayload,
        ]);
    }
}
