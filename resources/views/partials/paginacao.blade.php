{{-- Paginação padrão do SGR-M: setas de primeira/anterior/próxima/última página.
     Usa apenas o CSS do layout (o Tailwind não é carregado nas telas). --}}
@if ($paginator->hasPages())
    <div class="pagination-bar">
        <div class="pagination-info">
            @if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                Mostrando {{ $paginator->firstItem() }} a {{ $paginator->lastItem() }} de {{ $paginator->total() }} resultados
            @else
                Página {{ $paginator->currentPage() }}
            @endif
        </div>
        <nav role="navigation" aria-label="Navegação entre páginas">
            <ul class="pagination">
                @if ($paginator->onFirstPage())
                    <li><span class="is-disabled page-arrow" aria-hidden="true">«</span></li>
                    <li><span class="is-disabled page-arrow" aria-hidden="true">‹</span></li>
                @else
                    <li><a class="page-arrow" href="{{ $paginator->url(1) }}" title="Primeira página" aria-label="Primeira página">«</a></li>
                    <li><a class="page-arrow" href="{{ $paginator->previousPageUrl() }}" rel="prev" title="Página anterior" aria-label="Página anterior">‹</a></li>
                @endif

                @isset($elements)
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <li><span class="is-dots page-number">{{ $element }}</span></li>
                        @endif
                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                @if ($page == $paginator->currentPage())
                                    <li><span class="is-current" aria-current="page">{{ $page }}</span></li>
                                @else
                                    <li><a class="page-number" href="{{ $url }}" aria-label="Ir para a página {{ $page }}">{{ $page }}</a></li>
                                @endif
                            @endforeach
                        @endif
                    @endforeach
                @endisset

                @if ($paginator->hasMorePages())
                    <li><a class="page-arrow" href="{{ $paginator->nextPageUrl() }}" rel="next" title="Próxima página" aria-label="Próxima página">›</a></li>
                    @if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                        <li><a class="page-arrow" href="{{ $paginator->url($paginator->lastPage()) }}" title="Última página" aria-label="Última página">»</a></li>
                    @endif
                @else
                    <li><span class="is-disabled page-arrow" aria-hidden="true">›</span></li>
                    <li><span class="is-disabled page-arrow" aria-hidden="true">»</span></li>
                @endif
            </ul>
        </nav>
    </div>
@endif
