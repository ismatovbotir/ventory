{{-- Simple previous / next pagination in the Ventory style. Use: $items->links('partials.pagination') --}}
@if ($paginator->hasPages())
    <ul class="pagination">
        <li class="{{ $paginator->onFirstPage() ? 'disabled' : '' }}">
            @if ($paginator->onFirstPage())<span>‹</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev">‹</a>@endif
        </li>
        <li class="disabled"><span>{{ $paginator->currentPage() }}</span></li>
        <li class="{{ $paginator->hasMorePages() ? '' : 'disabled' }}">
            @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">›</a>@else<span>›</span>@endif
        </li>
    </ul>
@endif
