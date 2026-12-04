@props(['paginator'])
@if($paginator->hasPages())
<nav class="pagination" aria-label="Paginering">
    @if($paginator->previousPageUrl())<a class="button secondary small" href="{{ $paginator->previousPageUrl() }}">← Vorige</a>@else<span class="button secondary small disabled">← Vorige</span>@endif
    <span>Pagina {{ $paginator->currentPage() }} van {{ $paginator->lastPage() }}</span>
    @if($paginator->nextPageUrl())<a class="button secondary small" href="{{ $paginator->nextPageUrl() }}">Volgende →</a>@else<span class="button secondary small disabled">Volgende →</span>@endif
</nav>
@endif
