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

    <section class="figma-hero" aria-labelledby="page-title">
        <div class="figma-hero-content">
            <h1 id="page-title">FIND RIDING GEAR THAT MATCHES YOUR STYLE</h1>
            <p>Browse protective riding gloves, guards, long sleeves, tees, and moto essentials crafted for everyday riders.</p>
            <a href="#catalog-grid" class="figma-pill-btn">Shop Now</a>
            <div class="figma-hero-stats">
                <div>
                    <strong>{{ $products->count() }}+</strong>
                    <span>Riding Essentials</span>
                </div>
                <div>
                    <strong>{{ $categories->count() }}</strong>
                    <span>Gear Categories</span>
                </div>
                <div>
                    <strong>PH</strong>
                    <span>Nationwide COD &amp; GCash</span>
                </div>
            </div>
        </div>
    </section>

    <section id="catalog-grid" aria-labelledby="categories-title">
        <h2 id="categories-title" class="section-title">Shop by category</h2>
        <div class="category-filters" aria-label="Product categories">
            <a href="{{ route('catalog', array_filter(['q' => $q, 'sort' => $sort !== 'name_asc' ? $sort : null])) }}"
               class="filter-button"
               aria-pressed="{{ $activeCategoryId === null ? 'true' : 'false' }}">
                All
            </a>
            @foreach ($categories as $category)
                <a href="{{ route('catalog', array_filter(['category' => $category->id, 'q' => $q, 'sort' => $sort !== 'name_asc' ? $sort : null])) }}"
                   class="filter-button"
                   aria-pressed="{{ $activeCategoryId === $category->id ? 'true' : 'false' }}">
                    {{ $category->name }}
                </a>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="products-title">
        <div class="section-heading">
            <div>
                <h2 id="products-title" class="section-title">
                    @if ($q !== '')
                        Search results for "{{ $q }}"
                    @else
                        Shop all gear
                    @endif
                </h2>
                @if ($q !== '')
                    <p style="margin: 4px 0 0; font-size: 0.85rem;">
                        <a href="{{ route('catalog', array_filter(['category' => $activeCategoryId])) }}" class="continue-shopping">Clear search</a>
                    </p>
                @endif
            </div>

            <div class="catalog-toolbar">
                <p class="product-count" aria-live="polite">{{ $products->count() }} {{ Str::plural('product', $products->count()) }}</p>
                <form method="GET" action="{{ route('catalog') }}" class="catalog-sort-form">
                    @if ($activeCategoryId)
                        <input type="hidden" name="category" value="{{ $activeCategoryId }}">
                    @endif
                    @if ($q !== '')
                        <input type="hidden" name="q" value="{{ $q }}">
                    @endif
                    <select name="sort" aria-label="Sort products" onchange="this.form.submit()">
                        <option value="name_asc" {{ $sort === 'name_asc' ? 'selected' : '' }}>Sort: A–Z</option>
                        <option value="price_asc" {{ $sort === 'price_asc' ? 'selected' : '' }}>Price: Low to High</option>
                        <option value="price_desc" {{ $sort === 'price_desc' ? 'selected' : '' }}>Price: High to Low</option>
                    </select>
                </form>
            </div>
        </div>

        <div class="product-grid" aria-live="polite">
            @forelse ($products as $product)
                <button type="button"
                        class="product-card"
                        data-open-product="{{ $product->id }}">
                    @if ($product->image_url)
                        <div class="product-card-thumb">
                            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy">
                        </div>
                    @endif
                    <span class="product-category">{{ $product->category?->name }}</span>
                    <h3 class="product-name">{{ $product->name }}</h3>
                    <div class="product-card-meta">
                        <p class="product-price">
                            @if ($product->from_price === null)
                                Unavailable
                            @elseif ($product->total_stock < 1)
                                ₱{{ number_format($product->from_price, 2) }} · <span class="status-badge status-cancelled" style="font-size: 0.7rem;">Out of stock</span>
                            @else
                                From ₱{{ number_format($product->from_price, 2) }}
                            @endif
                        </p>
                        @if ($product->review_count > 0)
                            <span class="product-rating">★ {{ number_format($product->avg_rating, 1) }} ({{ $product->review_count }})</span>
                        @endif
                    </div>
                </button>
            @empty
                <p class="empty-message">No products match your current filter or search.</p>
            @endforelse
        </div>
    </section>
</main>

<dialog id="product-dialog" class="product-dialog" aria-labelledby="detail-name">
    <button id="close-dialog" class="close-button" type="button" aria-label="Close product details">Close ×</button>
    <div id="detail-image-wrap" class="detail-image-wrap" hidden>
        <img id="detail-image" src="" alt="">
    </div>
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
    <p id="variant-stock" class="variant-stock" aria-live="polite"></p>

    @auth
        @if (auth()->user()->role === 'customer')
            <form method="POST" action="{{ route('cart.items.store') }}" id="add-to-cart-form" class="dialog-cart-form">
                @csrf
                <input type="hidden" name="variant_id" id="selected-variant-id" value="">
                <div class="dialog-cart-row">
                    <div>
                        <label class="quantity-label" for="detail-quantity">Quantity</label>
                        <input id="detail-quantity" name="quantity" class="quantity-input" type="number" min="1" max="99" step="1" value="1" required>
                    </div>
                    <button id="add-to-cart" class="secondary-button ui-btn" type="submit">Add to cart</button>
                    <button id="buy-now-btn" class="add-button ui-btn" type="submit" formaction="{{ route('checkout.buy-now') }}">Buy now</button>
                </div>
            </form>
        @endif
    @else
        <div class="dialog-cart-row" style="margin-top: 16px;">
            <a href="{{ route('login') }}" class="checkout-button">Sign in to add to cart</a>
        </div>
    @endauth

    <div id="detail-reviews-section" style="margin-top: 18px; padding-top: 14px; border-top: 1px solid #e0e4e0;">
        <h3 id="detail-reviews-heading" style="margin: 0 0 10px; font-size: 0.95rem;">Customer reviews</h3>
        <div id="detail-reviews-list" style="display: grid; gap: 10px; max-height: 220px; overflow-y: auto;"></div>
    </div>
</dialog>
@endsection

@push('scripts')
<script>
(() => {
    const products = @json($productsPayload);
    const dialog = document.getElementById('product-dialog');
    if (!dialog) return;

    const imageWrap = document.getElementById('detail-image-wrap');
    const imageEl = document.getElementById('detail-image');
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
    const buyNowBtn = document.getElementById('buy-now-btn');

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
            if (buyNowBtn) buyNowBtn.disabled = true;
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
        if (buyNowBtn) buyNowBtn.disabled = v.stock < 1;
    }

    document.querySelectorAll('[data-open-product]').forEach(btn => {
        btn.addEventListener('click', () => {
            const product = products[btn.dataset.openProduct];
            if (!product) return;
            currentProduct = product;
            categoryEl.textContent = product.categoryName;
            nameEl.textContent = product.name;
            descEl.textContent = product.description || '';

            if (product.imageUrl) {
                imageEl.src = product.imageUrl;
                imageEl.alt = product.name;
                imageWrap.hidden = false;
            } else {
                imageWrap.hidden = true;
            }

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
            renderReviews(product);
            dialog.showModal();
        });
    });

    function renderReviews(product) {
        const heading = document.getElementById('detail-reviews-heading');
        const list = document.getElementById('detail-reviews-list');
        if (!heading || !list) return;

        list.replaceChildren();
        if (!product.reviewCount) {
            heading.textContent = 'Customer reviews';
            const empty = document.createElement('p');
            empty.style.cssText = 'margin: 0; font-size: 0.84rem; color: #68736c;';
            empty.textContent = 'No verified reviews yet for this product.';
            list.append(empty);
            return;
        }

        heading.textContent = `Customer reviews · ★ ${Number(product.avgRating).toFixed(1)} (${product.reviewCount})`;
        (product.reviews || []).forEach(r => {
            const card = document.createElement('div');
            card.style.cssText = 'border: 1px solid #e2e7e3; border-radius: 8px; padding: 10px; background: #fafbfa; font-size: 0.84rem;';

            const top = document.createElement('div');
            top.style.cssText = 'display: flex; justify-content: space-between; gap: 8px; font-weight: 700; color: #1e2d26;';
            const author = document.createElement('span');
            author.textContent = `${r.author} · ${'★'.repeat(r.rating)}${'☆'.repeat(5 - r.rating)}`;
            const date = document.createElement('span');
            date.style.cssText = 'font-weight: 400; color: #68736c; font-size: 0.78rem;';
            date.textContent = r.date || '';
            top.append(author, date);
            card.append(top);

            const meta = document.createElement('p');
            meta.style.cssText = 'margin: 2px 0 6px; font-size: 0.76rem; color: #5b6860;';
            meta.textContent = r.variant;
            card.append(meta);

            if (r.tags && r.tags.length) {
                const tagsWrap = document.createElement('div');
                tagsWrap.style.cssText = 'display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 6px;';
                r.tags.forEach(t => {
                    const pill = document.createElement('span');
                    pill.style.cssText = 'background: #eaf3dc; color: #263f30; border-radius: 999px; padding: 2px 8px; font-size: 0.74rem; font-weight: 600;';
                    pill.textContent = t;
                    tagsWrap.append(pill);
                });
                card.append(tagsWrap);
            }

            if (r.comment) {
                const body = document.createElement('p');
                body.style.cssText = 'margin: 0 0 6px; color: #354239;';
                body.textContent = r.comment;
                card.append(body);
            }

            if (r.imageUrl) {
                const link = document.createElement('a');
                link.href = r.imageUrl;
                link.target = '_blank';
                link.rel = 'noopener';
                const img = document.createElement('img');
                img.src = r.imageUrl;
                img.alt = 'Customer review photo';
                img.style.cssText = 'max-width: 96px; max-height: 96px; border-radius: 6px; object-fit: cover; border: 1px solid #d5ddd6;';
                link.append(img);
                card.append(link);
            }

            list.append(card);
        });
    }

    sizeSelect.addEventListener('change', syncColors);
    colorSelect.addEventListener('change', syncSelectedVariant);
    document.getElementById('close-dialog').addEventListener('click', () => dialog.close());
})();
</script>
@endpush
