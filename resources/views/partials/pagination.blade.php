@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Sayfalama" class="mt-6 flex items-center justify-between gap-3">
        <p class="text-xs text-white/50">
            {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} / {{ $paginator->total() }} kayıt
        </p>
        <div class="flex gap-2">
            @if ($paginator->onFirstPage())
                <span class="btn-glass btn-sm opacity-40" aria-disabled="true">← Önceki</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-glass btn-sm">← Önceki</a>
            @endif
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-glass btn-sm">Sonraki →</a>
            @else
                <span class="btn-glass btn-sm opacity-40" aria-disabled="true">Sonraki →</span>
            @endif
        </div>
    </nav>
@endif
