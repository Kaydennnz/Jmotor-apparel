@extends('layouts.store')

@section('title', 'Jmotor Apparel | Motor Apparel Shop')

@section('content')
<main class="store">
    @if (session('status'))
        <p class="success-banner" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="page-message" role="alert">{{ $errors->first() }}</p>
    @endif

    <section class="intro" aria-labelledby="page-title">
        <p class="eyebrow">Gear up and ride</p>
        <h1 id="page-title">Made for the ride.</h1>
        <p>Browse motorcycle apparel and essentials from Jmotor.</p>
    </section>

    <section aria-labelledby="categories-title">
        <h2 id="categories-title" class="section-title">Shop by category</h2>
        <div class="category-filters" aria-label="Product categories">
            <a href="{{ route('catalog') }}"
               class="filter-button"
               style="text-decoration: none;"
               aria-pressed="{{ $activeCategoryId === null ? 'true' : 'false' }}">
                All
            </a>
            @foreach ($categories as $category)
                <a href="{{ route('catalog', ['category' => $category->id]) }}"
                   class="filter-button"
                   style="text-decoration: none;"
                   aria-pressed="{{ $activeCategoryId === $category->id ? 'true' : 'false' }}">
                    {{ $category->name }}
                </a>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="products-title">
        <div class="section-heading">
            <h2 id="products-title" class="section-title">Shop all gear</h2>
            <p class="product-count" aria-live="polite">{{ $products->count() }} {{ Str::plural('product', $products->count()) }}</p>
        </div>

        <div class="product-grid" aria-live="polite">
            @forelse ($products as $product)
                <button type="button"
                        class="product-card"
                        data-open-product="{{ $product->id }}">
                    <span class="product-category">{{ $product->category?->name }}</span>
                    <h3 class="product-name">{{ $product->name }}</h3>
                    @if ($product->description)
                        <p style="margin: 0 0 14px; color: #66716b; font-size: 0.9rem; line-height: 1.45;">
                            {{ Str::limit($product->description, 110) }}
                        </p>
                    @endif
                    <p class="product-price">
                        @if ($product->from_price !== null)
                            From ₱{{ number_format($product->from_price, 2) }}
                        @else
                            Unavailable
                        @endif
                    </p>
                </button>
            @empty
                <p class="empty-message">No products found in this category.</p>
            @endforelse
        </div>
    </section>
</main>

<dialog id="product-dialog" class="product-dialog" aria-labelledby="detail-name">
    <button id="close-dialog" class="close-button" type="button" aria-label="Close product details">Close</button>
    <p id="detail-category" class="eyebrow"></p>
    <h2 id="detail-name"></h2>
    <p id="detail-description" class="detail-description"></p>

    <div class="variant-pickers">
        <div>
            <label for="size-picker">Size</label>
            <select id="size-picker"></select>
        </div>
        <div>
            <label for="color-picker">Color</label>
            <select id="color-picker"></select>
        </div>
    </div>

    <p id="variant-price" class="variant-price"></p>
    <p id="variant-stock" class="variant-stock" aria-live="polite" style="color: #66716b; font-size: 0.9rem;"></p>

    @auth
        @if (auth()->user()->role === 'customer')
            <form method="POST" action="{{ route('cart.items.store') }}" id="add-to-cart-form">
                @csrf
                <input type="hidden" name="variant_id" id="selected-variant-id" value="">
                <label class="quantity-label" for="detail-quantity">Quantity</label>
                <input id="detail-quantity" name="quantity" class="quantity-input" type="number" min="1" max="99" step="1" value="1" required>
                <button id="add-to-cart" class="add-button" type="submit" style="margin-top: 16px;">Add to cart</button>
            </form>
        @endif
    @else
        <p style="margin-top: 16px;">
            <a href="{{ route('login') }}" class="checkout-button" style="width: 100%;">Sign in to add to cart</a>
        </p>
    @endauth
</dialog>
@endsection

@push('scripts')
<script>
(() => {
    const products = @json($productsPayload);
    const dialog = document.getElementById('product-dialog');
    if (!dialog) return;

    const categoryEl = document.getElementById('detail-category');
    const nameEl = document.getElementById('detail-name');
    const descEl = document.getElementById('detail-description');
    const sizeSelect = document.getElementById('size-picker');
    const colorSelect = document.getElementById('color-picker');
    const priceEl = document.getElementById('variant-price');
    const stockEl = document.getElementById('variant-stock');
    const variantInput = document.getElementById('selected-variant-id');
    const qtyInput = document.getElementById('detail-quantity');
    const addBtn = document.getElementById('add-to-cart');

    let currentProduct = null;

    function syncColors() {
        if (!currentProduct) return;
        const selectedSize = sizeSelect.value;
        const matching = currentProduct.variants.filter(v => v.size === selectedSize);
        const prevColor = colorSelect.value;
        colorSelect.replaceChildren();
        matching.forEach(v => {
            const opt = document.createElement('option');
            opt.value = v.color;
            opt.textContent = v.color;
            colorSelect.append(opt);
        });
        if (matching.some(v => v.color === prevColor)) {
            colorSelect.value = prevColor;
        }
        syncSelectedVariant();
    }

    function syncSelectedVariant() {
        if (!currentProduct) return;
        const v = currentProduct.variants.find(
            item => item.size === sizeSelect.value && item.color === colorSelect.value
        ) || currentProduct.variants[0];

        if (!v) {
            priceEl.textContent = 'Unavailable';
            stockEl.textContent = 'Out of stock';
            if (variantInput) variantInput.value = '';
            if (addBtn) addBtn.disabled = true;
            return;
        }

        priceEl.textContent = '₱' + Number(v.price).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        stockEl.textContent = v.stock > 0 ? `${v.stock} in stock` : 'Out of stock';
        if (variantInput) variantInput.value = String(v.id);
        if (qtyInput) {
            qtyInput.max = String(Math.min(99, Math.max(1, v.stock)));
            if (Number(qtyInput.value) > v.stock && v.stock > 0) qtyInput.value = String(v.stock);
        }
        if (addBtn) addBtn.disabled = v.stock < 1;
    }

    document.querySelectorAll('[data-open-product]').forEach(btn => {
        btn.addEventListener('click', () => {
            const product = products[btn.dataset.openProduct];
            if (!product) return;
            currentProduct = product;
            categoryEl.textContent = product.categoryName;
            nameEl.textContent = product.name;
            descEl.textContent = product.description || '';

            const sizes = [...new Set(product.variants.map(v => v.size))];
            sizeSelect.replaceChildren();
            sizes.forEach(size => {
                const opt = document.createElement('option');
                opt.value = size;
                opt.textContent = size;
                sizeSelect.append(opt);
            });
            if (qtyInput) qtyInput.value = '1';
            syncColors();
            dialog.showModal();
        });
    });

    sizeSelect.addEventListener('change', syncColors);
    colorSelect.addEventListener('change', syncSelectedVariant);
    document.getElementById('close-dialog').addEventListener('click', () => dialog.close());
})();
</script>
@endpush
