@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Categories | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-categories-heading">
    <div class="panel-section-header">
        <h1 id="admin-categories-heading">Categories</h1>
    </div>

    <section class="admin-card" style="margin-bottom: 18px;">
        <h2 style="margin-top: 0;">Add category</h2>
        <form method="POST" action="{{ route('admin.categories.store') }}" class="inline-action-form">
            @csrf
            <input type="text" name="name" maxlength="100" placeholder="New category name (e.g. Helmets)" required
                   aria-label="New category name" style="min-width: 260px;">
            <button type="submit" class="add-button admin-small-button">Add category</button>
        </form>
    </section>

    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Category Name</th>
                    <th scope="col">Products</th>
                    <th scope="col">Rename</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td>#{{ $category->id }}</td>
                        <td><strong>{{ $category->name }}</strong></td>
                        <td>{{ $category->products_count }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.categories.update', $category) }}" class="inline-action-form"
                                  data-confirm="Rename category {{ $category->name }}?">
                                @csrf
                                @method('PATCH')
                                <input type="text" name="name" maxlength="100" value="{{ $category->name }}" required
                                       aria-label="Rename {{ $category->name }}">
                                <button type="submit" class="admin-small-button">Save</button>
                            </form>
                            @if ($category->products_count === 0)
                                <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="inline-action-form"
                                      style="display: inline-flex; margin-left: 6px;"
                                      data-confirm="Delete unused category {{ $category->name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="danger-button admin-small-button">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="panel-empty">No categories yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
