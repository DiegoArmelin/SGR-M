{{-- Cabeçalho de coluna ordenável: alterna crescente/decrescente e volta à página 1. --}}
@php
    $ativa = ($ordenar ?? null) === $coluna;
    $proxima = $ativa && ($direcao ?? 'asc') === 'asc' ? 'desc' : 'asc';
    $seta = $ativa ? (($direcao ?? 'asc') === 'asc' ? '▲' : '▼') : '⇅';
@endphp
<a class="sort-link {{ $ativa ? 'active' : '' }}"
   href="{{ request()->fullUrlWithQuery(['ordenar' => $coluna, 'direcao' => $proxima, ($parametroPagina ?? 'page') => null]) }}"
   title="Ordenar por {{ mb_strtolower($rotulo) }}">
    {{ $rotulo }} <span class="sort-arrow" aria-hidden="true">{{ $seta }}</span>
</a>
