@if ($page->hasPages())
<nav class="pager" aria-label="Pagination">
    @if ($page->previousPageUrl()) <a href="{{ $page->withQueryString()->previousPageUrl() }}">Previous</a> @endif
    <span>Page {{ $page->currentPage() }} of {{ $page->lastPage() }}</span>
    @if ($page->nextPageUrl()) <a href="{{ $page->withQueryString()->nextPageUrl() }}">Next</a> @endif
</nav>
@endif
