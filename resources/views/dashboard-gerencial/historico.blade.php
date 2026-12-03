@extends('layouts.app')
@section('title','Histórico de substituições — SGR-M')
@push('styles')
@include('dashboard-gerencial.partials.historico-estilos')
<style>
.hg-tabs{display:flex;gap:6px;margin-bottom:24px;border-bottom:2px solid #cbd5e1}
.hg-tabs a{padding:13px 22px;text-decoration:none;color:#475569;font-weight:bold}
.hg-tabs .selected{background:#eff6ff;border-bottom:3px solid #2563eb;color:#17365d}
.hg-presets{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:0 0 14px}
.hg-period-nav{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:6px 0 4px}
.hg-period-nav strong{color:#17365d}
.hg-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:18px 0}
.hg-button{display:inline-block;background:#17365d;color:#fff;padding:12px 16px;text-decoration:none;border-radius:6px}
.hg-summaries{display:flex;gap:12px;flex-wrap:wrap;margin:20px 0}
.hg-summary{flex:1;min-width:120px;background:#eff6ff;border:1px solid #bfdbfe;padding:14px;border-radius:8px}
.hg-summary strong{display:block;font-size:27px;color:#17365d}
</style>
@endpush
@section('content')
<main class="container container-wide">
    <section class="card">
        <h1 class="page-title">Indicadores do SGR-M</h1>
        @php $local = array_intersect_key($filtros, array_flip(['frota', 'trem', 'carro', 'tipo'])); @endphp
        <nav class="hg-tabs" aria-label="Abas de indicadores">
            <a href="{{ route('dashboard.gerencial', $local) }}">Visão geral</a>
            <a href="{{ route('dashboard.historico', $local) }}" class="selected" aria-current="page">Histórico de substituições</a>
        </nav>
        <p class="page-subtitle">Consulte as substituições registradas. Ao abrir, os indicadores mostram os últimos seis meses; ao filtrar, refletem o período, a localização, o tipo e o motivo selecionados.</p>
        <p class="hg-muted" style="padding:10px;background:#fff7ed;border-radius:6px"><strong>Atenção:</strong> a base de demonstração pode incluir registros acadêmicos sintéticos (séries HIST). Os totais apresentados não devem ser interpretados como dados operacionais reais.</p>

        {{-- Todos os filtros alimentam os cards e os gráficos. Sem datas, o gráfico
             temporal mostra os últimos seis meses; com datas, o período filtrado. --}}
        <form method="GET" action="{{ route('dashboard.historico') }}" class="filters-panel" data-localizacao>
            <div class="filters-grid">
                <div class="form-group"><label class="form-label" for="inicio">Data inicial</label>
                    <input class="form-control" type="date" name="inicio" id="inicio" value="{{ $filtros['inicio'] ?? '' }}"></div>
                <div class="form-group"><label class="form-label" for="fim">Data final</label>
                    <input class="form-control" type="date" name="fim" id="fim" value="{{ $filtros['fim'] ?? '' }}"></div>
                <div class="form-group"><label class="form-label" for="tipo">Tipo de equipamento</label>
                    <select class="form-control" name="tipo" id="tipo" data-nivel="tipo">
                        <option value="">Rodeiros e motores</option>
                        <option value="rodeiro" @selected(($filtros['tipo'] ?? '') === 'rodeiro')>Rodeiros</option>
                        <option value="motor" @selected(($filtros['tipo'] ?? '') === 'motor')>Motores</option>
                    </select></div>
                @include('partials.filtro-localizacao')
                <div class="form-group"><label class="form-label" for="motivo_id">Defeito / motivo da troca</label>
                    <select class="form-control" name="motivo_id" id="motivo_id" data-nivel="motivo">
                        <option value="">Todos</option>
                        @foreach($motivosCatalogo as $motivo)
                            <option value="{{ $motivo->id }}" data-tipo="{{ $motivo->tipo_equipamento }}" @selected(($filtros['motivo_id'] ?? '') == $motivo->id)>{{ ucfirst($motivo->tipo_equipamento) }} — {{ $motivo->descricao }}</option>
                        @endforeach
                    </select></div>
                <div class="filters-actions">
                    <button class="btn-primary" type="submit">Filtrar</button>
                    <a class="btn btn-ghost" href="{{ route('dashboard.historico') }}">Limpar filtros</a>
                </div>
            </div>
            <div class="hg-presets">
                <span class="muted">Períodos rápidos:</span>
                @foreach([3 => '3 meses', 6 => '6 meses', 12 => '12 meses', 24 => '24 meses'] as $qtd => $rotulo)
                    <a class="btn btn-secondary btn-sm" href="{{ route('dashboard.historico', array_merge($filtros, ['inicio' => now()->startOfMonth()->subMonths($qtd - 1)->toDateString(), 'fim' => now()->toDateString()])) }}">{{ $rotulo }}</a>
                @endforeach
                <a class="btn btn-secondary btn-sm" href="{{ route('dashboard.historico', array_merge($filtros, ['inicio' => now()->startOfYear()->toDateString(), 'fim' => now()->toDateString()])) }}">Ano atual</a>
            </div>
        </form>

        <div class="hg-actions">
            {{-- Os filtros são transmitidos para uma página de impressão.
                 Navegador: Imprimir > Salvar como PDF, preservando os gráficos. --}}
            <a class="btn btn-primary" target="_blank" rel="noopener"
                href="{{ route('dashboard.historico.imprimir', $filtros) }}">Exportar PDF</a>
            <span class="hg-muted">Abre a versão para impressão; escolha “Salvar como PDF” no navegador.</span>
        </div>

        <div class="hg-summaries">
            <div class="hg-summary"><small>Substituições no período{{ ($dados['periodo_filtrado'] ?? false) ? '' : ' (últimos 6 meses)' }}</small><strong>{{ $dados['total'] }}</strong></div>
            <div class="hg-summary"><small>Rodeiros</small><strong>{{ $dados['totais']['rodeiro'] }}</strong></div>
            <div class="hg-summary"><small>Motores</small><strong>{{ $dados['totais']['motor'] }}</strong></div>
        </div>
        {{-- Setas: deslocam o período do gráfico pelo mesmo número de meses. --}}
        @php
            $pIni = \Carbon\Carbon::parse($dados['periodo_grafico'][0]);
            $pFim = \Carbon\Carbon::parse($dados['periodo_grafico'][1]);
            $nMeses = (int) round(abs($pIni->diffInMonths($pFim->copy()->startOfMonth()))) + 1;
            $urlPeriodo = fn ($ini, $fim) => route('dashboard.historico', array_merge($filtros, [
                'inicio' => $ini->toDateString(), 'fim' => $fim->toDateString(),
            ]));
            $anteriorIni = $pIni->copy()->subMonths($nMeses);
            $anteriorFim = $pIni->copy()->subDay();
            $proximoIni = $pFim->copy()->addDay()->startOfMonth();
            $proximoFim = $proximoIni->copy()->addMonths($nMeses - 1)->endOfMonth();
            $temProximo = $proximoIni->lte(now());
            if ($proximoFim->gt(now())) { $proximoFim = now(); }
        @endphp
        <nav class="hg-period-nav" aria-label="Navegação entre períodos do gráfico">
            <a class="btn btn-secondary btn-sm" href="{{ $urlPeriodo($anteriorIni, $anteriorFim) }}">‹ {{ $nMeses }} {{ $nMeses === 1 ? 'mês anterior' : 'meses anteriores' }}</a>
            <span class="muted">Período exibido: <strong>{{ $pIni->format('d/m/Y') }}</strong> a <strong>{{ $pFim->format('d/m/Y') }}</strong></span>
            @if($temProximo)
                <a class="btn btn-secondary btn-sm" href="{{ $urlPeriodo($proximoIni, $proximoFim) }}">{{ $nMeses === 1 ? 'Mês seguinte' : 'Próximos ' . $nMeses . ' meses' }} ›</a>
            @else
                <span class="btn btn-secondary btn-sm" aria-disabled="true" style="opacity:.45;cursor:not-allowed">Próximos {{ $nMeses }} meses ›</span>
            @endif
        </nav>
        @include('dashboard-gerencial.partials.historico-graficos')
        <p class="hg-muted">Sem datas informadas, o gráfico mostra os últimos seis meses. Ao filtrar por data, o gráfico, os cards e as demais seções passam a refletir exatamente o período selecionado.</p>
    </section>
</main>
@endsection