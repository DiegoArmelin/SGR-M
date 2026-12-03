{{-- Filtros específicos de cada tabela: p_ (pendências), d_ (diâmetros), r_ (periodicidade). --}}
@php
    // Mantém os filtros e páginas das outras tabelas ao filtrar esta; os
    // campos e a página desta tabela são substituídos pelo formulário.
    $proprios = [$prefixo.'_frota', $prefixo.'_trem', $prefixo.'_carro', $prefixo.'_prioridade', $prefixo.'_pagina', 'tipo'];
    $outros = collect(request()->query())->except($proprios)->filter(fn ($v) => is_scalar($v) && $v !== '');
@endphp
<form method="GET" action="{{ route('ranking.index') }}#{{ ['p' => 'pendencias', 'd' => 'diametros', 'r' => 'periodicidades'][$prefixo] }}" class="rank-filters" data-prefix="{{ $prefixo }}">
    <input type="hidden" name="tipo" value="{{ $tipo }}">
    @foreach($outros as $nome => $valor)
        <input type="hidden" name="{{ $nome }}" value="{{ $valor }}">
    @endforeach
    <div>
        <label class="form-label" for="{{ $prefixo }}_frota">Frota</label>
        <select class="form-control rank-frota" name="{{ $prefixo }}_frota" id="{{ $prefixo }}_frota">
            <option value="">Todas as frotas</option>
            @foreach($frotas as $frota)
                <option value="{{ $frota->codigo }}" @selected(($filtros[$prefixo . '_frota'] ?? '') === $frota->codigo)>{{ $frota->codigo }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label" for="{{ $prefixo }}_trem">Trem</label>
        <select class="form-control rank-trem" name="{{ $prefixo }}_trem" id="{{ $prefixo }}_trem">
            <option value="">Todos os trens</option>
            @foreach($trens as $trem)
                <option value="{{ $trem->codigo }}" data-frota="{{ $trem->frota->codigo }}" @selected(($filtros[$prefixo . '_trem'] ?? '') === $trem->codigo)>{{ $trem->codigo }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label" for="{{ $prefixo }}_carro">Carro</label>
        <select class="form-control rank-carro" name="{{ $prefixo }}_carro" id="{{ $prefixo }}_carro">
            <option value="">Todos os carros</option>
            @foreach($trens as $trem)
                @foreach($trem->carros as $carro)
                    <option value="{{ $carro->codigo }}" data-trem="{{ $trem->codigo }}" data-frota="{{ $trem->frota->codigo }}"
                        @selected(($filtros[$prefixo . '_carro'] ?? '') === $carro->codigo)>{{ $carro->codigo }}</option>
                @endforeach
            @endforeach
        </select>
    </div>
    @if($mostrarPrioridade ?? false)
        <div>
            <label class="form-label" for="p_prioridade">Prioridade</label>
            <select class="form-control" name="p_prioridade" id="p_prioridade">
                <option value="">Todas</option>
                @foreach(['critica'=>'Crítica','alta'=>'Alta','media'=>'Média','baixa'=>'Baixa'] as $valor=>$rotulo)
                    <option value="{{ $valor }}" @selected(($filtros['p_prioridade'] ?? '') === $valor)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="rank-filter-actions">
        <button class="btn-primary" type="submit">Filtrar</button>
        <a class="btn btn-ghost" href="{{ route('ranking.index', array_merge(['tipo' => $tipo], $outros->all())) }}#{{ ['p' => 'pendencias', 'd' => 'diametros', 'r' => 'periodicidades'][$prefixo] }}">Limpar</a>
    </div>
</form>