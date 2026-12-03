@extends('layouts.app')

@section('title', 'Equipamentos — SGR-M')

@section('content')
@php
    $statusRotulos = ['estoque' => 'Em estoque', 'instalado' => 'Instalado', 'em_manutencao' => 'Em manutenção', 'inativo' => 'Inativo'];
    $statusCores = ['estoque' => 'badge-green', 'instalado' => 'badge-blue', 'em_manutencao' => 'badge-amber', 'inativo' => 'badge-gray'];
    $formatar = fn ($valor) => $valor !== null ? number_format((float) $valor, 2, ',', '.') : '—';
    $admin = auth()->user()->isAdministrador();
    $colunas = $tipo === 'rodeiro' ? 8 : 6;
@endphp
{{-- Filtros GET; cadastro e edição são exibidos somente ao administrador. --}}
<main class="container container-wide">
    <div class="card">
        <div class="page-header">
            <div>
                <h1 class="page-title">Equipamentos</h1>
                <p class="page-subtitle">Consulte rodeiros e motores cadastrados. Os dados de condição são informativos e não substituem avaliação técnica.</p>
            </div>
            @if($admin)
                <div class="page-actions">
                    <a class="btn btn-primary" href="{{ route('equipamentos.create', ['tipo' => $tipo]) }}">+ Novo equipamento</a>
                </div>
            @endif
        </div>

        @if(session('success'))<div class="alert-success" role="status">{{ session('success') }}</div>@endif

        <form action="{{ route('equipamentos.index') }}" method="GET" class="filters-panel">
            <input type="hidden" name="ordenar" value="{{ $ordenar }}">
            <input type="hidden" name="direcao" value="{{ $direcao }}">
            <div class="filters-grid">
                <div class="form-group">
                    <label class="form-label" for="tipo">Tipo de equipamento</label>
                    <select class="form-control" name="tipo" id="tipo">
                        <option value="rodeiro" @selected($tipo === 'rodeiro')>Rodeiros</option>
                        <option value="motor" @selected($tipo === 'motor')>Motores</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="numero_serie">Número de série</label>
                    <input class="form-control" id="numero_serie" name="numero_serie" type="text"
                           maxlength="50" value="{{ $numeroSerie }}" placeholder="Total ou parcial">
                </div>
                <div class="form-group">
                    <label class="form-label" for="status">Situação cadastral</label>
                    <select class="form-control" name="status" id="status">
                        <option value="">Todas</option>
                        @foreach ($statusRotulos as $valor => $rotulo)
                            <option value="{{ $valor }}" @selected($status === $valor)>{{ $rotulo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="frota">Frota (instalados)</label>
                    <select class="form-control" name="frota" id="frota">
                        <option value="">Todas</option>
                        @foreach ($frotas as $f)
                            <option value="{{ $f->codigo }}" @selected($frota === $f->codigo)>Frota {{ $f->codigo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="condicao">Condição</label>
                    <select class="form-control" name="condicao" id="condicao">
                        <option value="">Todas</option>
                        <option value="periodicidade_vencida" @selected($condicao === 'periodicidade_vencida')>Periodicidade &gt; 100%</option>
                        @if($tipo === 'rodeiro')
                            <option value="diametro_atencao" @selected($condicao === 'diametro_atencao')>Diâmetro &lt; 745 mm</option>
                            <option value="diametro_critico" @selected($condicao === 'diametro_critico')>Diâmetro ≤ 742 mm</option>
                        @endif
                        <option value="sem_medicao" @selected($condicao === 'sem_medicao')>Sem medição</option>
                    </select>
                </div>
                <div class="filters-actions">
                    <button class="btn-primary" type="submit">Filtrar</button>
                    <a class="btn btn-ghost" href="{{ route('equipamentos.index', ['tipo' => $tipo]) }}">Limpar</a>
                </div>
            </div>
        </form>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>@include('partials.ordenar', ['coluna' => 'numero_serie', 'rotulo' => 'Número de série'])</th>
                        <th>@include('partials.ordenar', ['coluna' => 'status', 'rotulo' => 'Situação'])</th>
                        <th>Localização atual</th>
                        @if ($tipo === 'rodeiro')
                            <th class="num">@include('partials.ordenar', ['coluna' => 'diametro_lr', 'rotulo' => 'Diâmetro LR (mm)'])</th>
                            <th class="num">@include('partials.ordenar', ['coluna' => 'diametro_lo', 'rotulo' => 'Diâmetro LO (mm)'])</th>
                        @endif
                        <th class="num">@include('partials.ordenar', ['coluna' => 'periodicidade', 'rotulo' => 'Periodicidade (%)'])</th>
                        <th>@include('partials.ordenar', ['coluna' => 'data_atualizacao_condicao', 'rotulo' => 'Atualização'])</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Renderiza os registros da página ou mostra uma mensagem de lista vazia. --}}
                    @forelse ($equipamentos as $equipamento)
                        @php $eixo = $equipamento->instalacoes->first()?->eixo; @endphp
                        <tr>
                            <td class="mono"><strong>{{ $equipamento->numero_serie }}</strong></td>
                            <td><span class="badge {{ $statusCores[$equipamento->status] ?? 'badge-gray' }}">{{ $statusRotulos[$equipamento->status] ?? $equipamento->status }}</span></td>
                            <td>
                                @if($eixo)
                                    <strong>{{ $eixo->carro->trem->codigo }}</strong> · {{ $eixo->carro->codigo }}-{{ $eixo->numero }}
                                    <div class="muted">Frota {{ $eixo->carro->trem->frota->codigo }}</div>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            @if ($tipo === 'rodeiro')
                                <td class="num">{{ $formatar($equipamento->diametro_lr) }}</td>
                                <td class="num">{{ $formatar($equipamento->diametro_lo) }}</td>
                            @endif
                            <td class="num">
                                @if($equipamento->periodicidade !== null && (float) $equipamento->periodicidade > 100)
                                    <span class="badge badge-red">{{ $formatar($equipamento->periodicidade) }}</span>
                                @else
                                    {{ $formatar($equipamento->periodicidade) }}
                                @endif
                            </td>
                            <td>{{ $equipamento->data_atualizacao_condicao?->format('d/m/Y') ?? '—' }}</td>
                            <td>
                                <div class="table-actions">
                                    @if($eixo)
                                        <a class="btn btn-ghost btn-sm" href="{{ route('equipamentos.historico', ['eixo' => $eixo->id]) }}">Histórico</a>
                                    @endif
                                    @if($admin)
                                        <a class="btn btn-secondary btn-sm" href="{{ route('equipamentos.edit', ['tipo' => $tipo, 'id' => $equipamento->id]) }}">Editar</a>
                                    @endif
                                    @if(!$eixo && !$admin)<span class="muted">—</span>@endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="{{ $colunas }}">Nenhum equipamento encontrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $equipamentos->links() }}
    </div>
</main>
@endsection
