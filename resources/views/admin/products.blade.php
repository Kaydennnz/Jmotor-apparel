@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Products & Stock | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-products-heading">
    <div class="panel-section-header">
        <h1 id="admin-products-heading">Products &amp; Stock</h1>
        <button type="button" class="add-button admin-action-button" onclick="document.getElementById('add-product-dialog').showModal()">
            Add product
        </button>
    </div>

    <form method="GET" action="{{ route('admin.products') }}" class="product-filters admin-products-filters">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search product name..." aria-label="Search product name">
        <select name="category" aria-label="Filter by category" onchange="this.form.submit()">
            <option value="">All categories</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" {{ $categoryId === $category->id ? 'selected' : '' }}>
                    {{ $category->name }}
                </option>
            @endforeach
        </select>
        <select name="status" aria-label="Filter by status" onchange="this.form.submit()">
            <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Active products</option>
            <option value="archived" {{ $statusFilter === 'archived' ? 'selected' : '' }}>Archived</option>
            <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>All</option>
        </select>
        <div style="display: flex; gap: 8px; align-items: center;">
            <button type="submit" class="add-button admin-small-button" style="width: auto;">Filter</button>
            @if ($q !== '' || $categoryId !== null || $statusFilter !== 'active')
                <a href="{{ route('admin.products') }}" class="secondary-button admin-small-button" style="width: auto; margin: 0;">Reset</a>
            @endif
        </div>
    </form>

    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">Product</th>
                    <th scope="col">Category</th>
                    <th scope="col">Status</th>
                    <th scope="col">Variants</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td>
                            <div class="admin-product-cell">
                                @if ($product->image_url)
                                    <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="admin-product-thumb">
                                @endif
                                <div>
                                    <strong>{{ $product->name }}</strong>
                                    @if ($product->description)
                                        <p class="admin-muted" style="margin: 4px 0 0;">{{ $product->description }}</p>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td>{{ $product->category?->name }}</td>
                        <td>
                            <span class="status-badge {{ $product->is_active ? 'status-paid' : 'status-cancelled' }}">
                                {{ $product->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        @php
                            $totalStock = (int) $product->variants->sum('stock');
                            $hasLowStock = $product->variants->contains(fn ($v) => $v->is_active && $v->stock <= 5);
                        @endphp
                        <td>
                            <strong>{{ $product->variants->count() }} {{ Str::plural('variant', $product->variants->count()) }}</strong>
                            <div class="admin-muted" style="font-size: 0.8rem; margin-top: 2px;">{{ $totalStock }} in stock</div>
                            @if ($hasLowStock)
                                <span class="status-badge status-pending" style="margin-top: 4px; display: inline-block;">Low stock</span>
                            @endif
                        </td>
                        <td>
                            <div class="table-actions admin-products-actions">
                                <button type="button"
                                        class="admin-small-button"
                                        onclick="document.getElementById('edit-product-{{ $product->id }}').showModal()">
                                    Edit
                                </button>
                                <button type="button"
                                        class="admin-small-button"
                                        onclick="document.getElementById('add-variant-{{ $product->id }}').showModal()">
                                    Add variant
                                </button>
                                <form method="POST" action="{{ route('admin.products.active', $product) }}"
                                      data-confirm="{{ $product->is_active ? 'Archive' : 'Restore' }} {{ $product->name }}?"
                                      data-confirm-danger="{{ $product->is_active ? 'true' : 'false' }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="active" value="{{ $product->is_active ? '0' : '1' }}">
                                    <button type="submit" class="{{ $product->is_active ? 'danger-button' : 'add-button' }} admin-small-button">
                                        {{ $product->is_active ? 'Archive' : 'Restore' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <tr class="variant-expand-row">
                        <td colspan="5">
                            <details>
                                <summary style="cursor: pointer; font-weight: 700; color: #263f30;">
                                    Manage {{ $product->variants->count() }} {{ Str::plural('variant', $product->variants->count()) }}
                                </summary>
                                <div class="admin-variant-list" style="margin-top: 10px;">
                                    @forelse ($product->variants as $variant)
                                        <div class="admin-variant-item">
                                            <form method="POST" action="{{ route('admin.variants.update', $variant) }}"
                                                  class="variant-inline-form"
                                                  data-confirm="Save changes to variant #{{ $variant->id }}?">
                                                @csrf
                                                @method('PATCH')
                                                <span style="font-weight: 700; min-width: 42px;">#{{ $variant->id }}</span>
                                                <input type="text" name="size" value="{{ $variant->size }}" maxlength="30" placeholder="Size" aria-label="Size" style="width: 88px;">
                                                <input type="text" name="color" value="{{ $variant->color }}" maxlength="50" placeholder="Color" aria-label="Color" style="width: 110px;">
                                                <input type="number" name="price" value="{{ (float) $variant->price }}" min="1" step="0.01" required aria-label="Price" style="width: 96px;">
                                                <input type="number" name="stock" value="{{ $variant->stock }}" min="0" step="1" required aria-label="Stock" style="width: 78px;">
                                                <input type="text" name="reason" maxlength="255" placeholder="Reason (if stock changed)" aria-label="Stock change reason" style="width: 180px;">
                                                <button type="submit" class="admin-small-button">Save</button>
                                            </form>

                                            <form method="POST" action="{{ route('admin.variants.active', $variant) }}"
                                                  data-confirm="{{ $variant->is_active ? 'Deactivate' : 'Reactivate' }} variant #{{ $variant->id }}?"
                                                  data-confirm-danger="{{ $variant->is_active ? 'true' : 'false' }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="active" value="{{ $variant->is_active ? '0' : '1' }}">
                                                <button type="submit" class="{{ $variant->is_active ? 'danger-button' : '' }} admin-small-button">
                                                    {{ $variant->is_active ? 'Deactivate' : 'Reactivate' }}
                                                </button>
                                            </form>
                                        </div>
                                    @empty
                                        <p class="admin-muted">No variants yet.</p>
                                    @endforelse
                                </div>
                            </details>

                            <dialog id="edit-product-{{ $product->id }}" class="ui-dialog">
                                <form method="POST" action="{{ route('admin.products.update', $product) }}" enctype="multipart/form-data" class="admin-form">
                                    @csrf
                                    @method('PATCH')
                                    <div class="ui-dialog-header">
                                        <h2 class="ui-dialog-title">Edit product</h2>
                                        <button class="ui-dialog-close" type="button" onclick="this.closest('dialog').close()">×</button>
                                    </div>
                                    <div class="ui-dialog-body">
                                        <div class="ui-field">
                                            <label>Name</label>
                                            <input name="name" type="text" maxlength="150" value="{{ $product->name }}" required>
                                        </div>
                                        <div class="ui-field">
                                            <label>Description</label>
                                            <textarea name="description" rows="3">{{ $product->description }}</textarea>
                                        </div>
                                        <div class="ui-field">
                                            <label>Category</label>
                                            <select name="category_id" required>
                                                @foreach ($categories as $cat)
                                                    <option value="{{ $cat->id }}" {{ $product->category_id === $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="ui-field">
                                            <label>Upload new image (optional)</label>
                                            <input name="image" type="file" accept="image/*">
                                        </div>
                                        <div class="ui-field">
                                            <label>Or image URL (optional)</label>
                                            <input name="image_url" type="text" maxlength="2048" value="{{ $product->image_url }}">
                                        </div>
                                        <label class="admin-active-field">
                                            <input type="checkbox" name="is_active" value="1" {{ $product->is_active ? 'checked' : '' }}>
                                            <span>Active</span>
                                        </label>
                                    </div>
                                    <div class="ui-dialog-footer">
                                        <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Cancel</button>
                                        <button type="submit" class="add-button ui-btn">Save</button>
                                    </div>
                                </form>
                            </dialog>

                            <dialog id="add-variant-{{ $product->id }}" class="ui-dialog">
                                <form method="POST" action="{{ route('admin.variants.store', $product) }}" class="admin-form">
                                    @csrf
                                    <div class="ui-dialog-header">
                                        <h2 class="ui-dialog-title">Add variant to {{ $product->name }}</h2>
                                        <button class="ui-dialog-close" type="button" onclick="this.closest('dialog').close()">×</button>
                                    </div>
                                    <div class="ui-dialog-body">
                                        <div class="ui-field">
                                            <label>Size</label>
                                            <input name="size" type="text" maxlength="30" placeholder="S, M, L, One Size...">
                                        </div>
                                        <div class="ui-field">
                                            <label>Color</label>
                                            <input name="color" type="text" maxlength="50" placeholder="Black, White...">
                                        </div>
                                        <div class="admin-form-grid">
                                            <div class="ui-field">
                                                <label>Price (PHP)</label>
                                                <input name="price" type="number" min="1" step="0.01" required>
                                            </div>
                                            <div class="ui-field">
                                                <label>Initial Stock</label>
                                                <input name="stock" type="number" min="0" step="1" value="0" required>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ui-dialog-footer">
                                        <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Cancel</button>
                                        <button type="submit" class="add-button ui-btn">Add variant</button>
                                    </div>
                                </form>
                            </dialog>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="panel-empty">No products match the current filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $products])
</section>

<dialog id="add-product-dialog" class="ui-dialog">
    <form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data" class="admin-form">
        @csrf
        <div class="ui-dialog-header">
            <h2 class="ui-dialog-title">Add product</h2>
            <button class="ui-dialog-close" type="button" onclick="this.closest('dialog').close()">×</button>
        </div>
        <div class="ui-dialog-body">
            <div class="ui-field">
                <label for="new-product-name">Name</label>
                <input id="new-product-name" name="name" type="text" maxlength="150" required>
            </div>
            <div class="ui-field">
                <label for="new-product-desc">Description</label>
                <textarea id="new-product-desc" name="description" rows="3"></textarea>
            </div>
            <div class="ui-field">
                <label for="new-product-cat">Category</label>
                <select id="new-product-cat" name="category_id" required>
                    <option value="" disabled selected>Choose a category</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label for="new-product-image">Product image (optional)</label>
                <input id="new-product-image" name="image" type="file" accept="image/*">
            </div>

            <div class="admin-panel-heading">
                <h3>Initial Variants</h3>
                <button type="button" id="add-variant-row-btn" class="secondary-button admin-inline-button">
                    + Add variant row
                </button>
            </div>
            <div id="new-variant-rows" class="admin-variant-rows">
                <fieldset class="admin-variant-row">
                    <legend>Variant #1</legend>
                    <div>
                        <label>Size</label>
                        <input type="text" name="variants[0][size]" maxlength="30" placeholder="M">
                    </div>
                    <div>
                        <label>Color</label>
                        <input type="text" name="variants[0][color]" maxlength="50" placeholder="Black">
                    </div>
                    <div>
                        <label>Price (PHP)</label>
                        <input type="number" name="variants[0][price]" min="1" step="0.01" required>
                    </div>
                    <div>
                        <label>Stock</label>
                        <input type="number" name="variants[0][stock]" min="0" step="1" value="10" required>
                    </div>
                </fieldset>
            </div>
        </div>
        <div class="ui-dialog-footer">
            <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Cancel</button>
            <button type="submit" class="add-button ui-btn">Create product</button>
        </div>
    </form>
</dialog>
@endsection

@push('scripts')
<script>
(() => {
    let idx = 1;
    const container = document.getElementById('new-variant-rows');
    const btn = document.getElementById('add-variant-row-btn');
    if (!container || !btn) return;
    btn.addEventListener('click', () => {
        const fs = document.createElement('fieldset');
        fs.className = 'admin-variant-row';
        fs.innerHTML = `
            <legend>Variant #${idx + 1}</legend>
            <div><label>Size</label><input type="text" name="variants[${idx}][size]" maxlength="30"></div>
            <div><label>Color</label><input type="text" name="variants[${idx}][color]" maxlength="50"></div>
            <div><label>Price (PHP)</label><input type="number" name="variants[${idx}][price]" min="1" step="0.01" required></div>
            <div><label>Stock</label><input type="number" name="variants[${idx}][stock]" min="0" step="1" value="0" required></div>
            <button type="button" class="admin-remove-button" onclick="this.closest('fieldset').remove()">Remove row</button>
        `;
        container.append(fs);
        idx++;
    });
})();
</script>
@endpush
