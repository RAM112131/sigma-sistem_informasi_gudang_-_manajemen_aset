@if ($paginator->hasPages())
    <nav class="md-mobile-pager" aria-label="Navigasi halaman">
        <a href="{{ $paginator->previousPageUrl() ?: '#' }}"
            class="md-mobile-pager-btn {{ $paginator->onFirstPage() ? 'is-disabled' : '' }}"
            @if ($paginator->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>&lsaquo; Sebelumnya</a>
        <span class="md-mobile-pager-info">{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
        <a href="{{ $paginator->nextPageUrl() ?: '#' }}"
            class="md-mobile-pager-btn {{ !$paginator->hasMorePages() ? 'is-disabled' : '' }}"
            @if (!$paginator->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>Berikutnya &rsaquo;</a>
    </nav>
@endif
<div class="md-desktop-pager">
    {{ $paginator->links() }}
</div>
