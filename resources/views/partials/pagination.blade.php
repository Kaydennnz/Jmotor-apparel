@if ($paginator->hasPages())
    <nav class="pagination-container" aria-label="Pagination" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 16px;">
        <span style="font-size: 0.88rem; color: #66716b;">
            Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} ({{ $paginator->total() }} total)
        </span>
        <div style="display: flex; gap: 8px;">
            @if ($paginator->onFirstPage())
                <button type="button" class="secondary-button admin-small-button" disabled style="width: auto; margin: 0;">Previous</button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="secondary-button admin-small-button" style="width: auto; margin: 0; text-decoration: none;">Previous</a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="secondary-button admin-small-button" style="width: auto; margin: 0; text-decoration: none;">Next</a>
            @else
                <button type="button" class="secondary-button admin-small-button" disabled style="width: auto; margin: 0;">Next</button>
            @endif
        </div>
    </nav>
@endif
