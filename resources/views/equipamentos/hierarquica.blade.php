@extends('layouts.app')

@section('title', 'Consulta hierárquica — SGR-M')

@push('styles')
<style>
    .hierarchy-filters { display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px; }
    .hierarchy-actions { margin: 14px 0 24px; }
    .hierarchy-summary { background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:12px;margin:20px 0; }
    .hierarchy-table { width:100%;border-collapse:collapse;text-align:left; }
    .hierarchy-table th,.hierarchy-table td { padding:12px;border-bottom:1px solid #e2e8f0;vertical-align:top; }
    .hierarchy-table th { background:#f1f5f9; }
    .status-note { font-size:13px;color:#64748b; }
    .hierarchy-nav { display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 16px; }
    .hierarchy-nav-group { display:flex;gap:6px;flex-wrap:wrap; }
    .hierarchy-nav .btn[aria-disabled="true"] { opacity:.45;pointer-events:none; }
    .hierarchy-carro-row td { background:#eaf3ff;font-size:15px;font-weight:700;color:#163b61; }
    .hierarchy-situation { display:inline-flex;align-items:center;gap:5px;border-radius:7px;padding:3px 7px;font-size:11px;font-weight:700;margin:3px 4px 3px 0; }
    .hierarchy-situation.critica { background:#fee2e2;color:#991b1b; }
    .hierarchy-situation.alta { background:#ffedd5;color:#9a3412; }
    .hierarchy-situation.media { background:#fef9c3;color:#854d0e; }
    .hierarchy-situation.baixa { background:#dcfce7;color:#166534; }
    .hierarchy-pending { font-size:12px;line-height:1.4;min-width:185px; }
    .hierarchy-pending-entry { margin-bottom:7px;padding-bottom:5px;border-bottom:1px dashed #e2e8f0; }
    .hierarchy-pending-entry:last-child { border:0;margin-bottom:0;padding-bottom:0; }
    .hierarchy-value-warning { font-weight:700;color:#b45309; }
    .hierarchy-value-critical { font-weight:800;color:#b91c1c; }
    .hierarchy-serial { font-size:12px;font-family:monospace;overflow-wrap:anywhere; }
    .hierarchy-actions-cell { min-width:120px; }
    .hierarchy-summary-title { margin:0 0 4px; }
    .hierarchy-table { min-width:980px; }
    @media (max-width:720px) { .hierarchy-filters {grid-template-columns:1fr;} }
</style>
@endpush

@section('content')
@php $statusRotulos = ['estoque' => 'Em estoque', 'instalado' => 'Instalado', 'em_manutencao' => 'Em manutenção', 'inativo' => 'Inativo']; @endphp
<main class="container">
    <section class="card">
        <h1 class="page-title">Consulta hierárquica de equipamentos</h1>
        <p>Selecione uma frota e um trem para visualizar todos os carros, eixos, rodeiros e motores instalados. Se desejar, filtre por um carro específico.</p>

        {{-- Formulário GET: não altera informações; as opções dependem da escolha anterior. --}}
        <form action="{{ route('equipamentos.hierarquica') }}" method="GET" id="consulta-hierarquica">
            <div class="hierarchy-filters">
                <div class="form-group">
                    <label for="frota_id" class="form-label">Frota</label>
                    <select name="frota_id" id="frota_id" class="form-control">
                        <option value="">Selecione uma frota</option>
                        @foreach($frotas as $frota)
                            <option value="{{ $frota->id }}" @selected($frotaId == $frota->id)>
                                Frota {{ $frota->codigo }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="trem_id" class="form-label">Trem</label>
                    <select name="trem_id" id="trem_id" class="form-control" @disabled(!$frotaId)>
                        <option value="">Selecione um trem</option>
                        @foreach($trens as $trem)
                            <option value="{{ $trem->id }}" @selected($tremId == $trem->id)>{{ $trem->codigo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="carro_id" class="form-label">Carro</label>
                    <select name="carro_id" id="carro_id" class="form-control" @disabled(!$tremId)>
                        <option value="">Todos os carros do trem</option>
                        @foreach($carros as $carro)
                            <option value="{{ $carro->id }}" @selected($carroId == $carro->id)>{{ $carro->codigo }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="hierarchy-actions">
                <button type="submit" class="btn-primary">Consultar</button>
                <a class="btn btn-ghost" href="{{ route('equipamentos.hierarquica') }}">Limpar seleção</a>
            </div>
        </form>

        @if(!$frotaId)
            <p class="status-note">Comece selecionando a frota.</p>
        @elseif(!$tremId)
            <p class="status-note">Agora selecione o trem da frota {{ $frotaSelecionada->codigo }}.</p>
        @else
            @if(session('success'))<div class="alert-success" role="status">{{ session('success') }}</div>@endif
            <div class="hierarchy-summary">
                <p class="hierarchy-summary-title">
                    <strong>Frota {{ $frotaSelecionada->codigo }} → Trem {{ $tremSelecionado->codigo }}</strong>
                    @if($carroSelecionado)
                        <strong> → Carro {{ $carroSelecionado->codigo }}</strong>
                    @else
                        <span class="status-note"> — todos os carros</span>
                    @endif
                </p>
                <span class="status-note">
                    {{ $carroSelecionado ? 1 : $carros->count() }} carro(s) selecionado(s) ·
                    {{ $eixos->count() }} eixo(s) ·
                    {{ $eixos->sum(fn ($e) => $e->instalacoesRodeiros->count()) }} rodeiro(s) instalado(s) ·
                    {{ $eixos->sum(fn ($e) => $e->instalacoesMotores->count()) }} motor(es) instalado(s)
                </span>
            </div>

            @php
                $urlTrem = fn ($item) => $item ? route('equipamentos.hierarquica', array_filter([
                    'frota_id' => $frotaId, 'trem_id' => $item['trem']->id,
                    'carro_id' => $item['carro']?->id,
                ])) : '#';
                $urlCarro = fn ($item) => $item ? route('equipamentos.hierarquica', [
                    'frota_id' => $frotaId, 'trem_id' => $tremId, 'carro_id' => $item->id,
                ]) : '#';
                $prioridadesRotulos = [
                    'critica' => 'Crítica', 'alta' => 'Alta',
                    'media' => 'Média', 'baixa' => 'Baixa',
                ];
            @endphp

            <nav class="hierarchy-nav" aria-label="Navegação entre carros e trens">
                <div class="hierarchy-nav-group">
                    <a class="btn btn-secondary btn-sm"
                       href="{{ $urlTrem($navegacao['tremAnterior']) }}"
                       @if(!$navegacao['tremAnterior']) aria-disabled="true" @endif>
                        « Trem {{ $navegacao['tremAnterior']['trem']->codigo ?? 'anterior' }}
                    </a>
                    @if($carroSelecionado)
                        <a class="btn btn-secondary btn-sm" href="{{ $urlCarro($navegacao['carroAnterior']) }}"
                            @if(!$navegacao['carroAnterior']) aria-disabled="true" @endif>
                            ‹ Carro {{ $navegacao['carroAnterior']->codigo ?? 'anterior' }}
                        </a>
                        <a class="btn btn-ghost btn-sm" href="{{ route('equipamentos.hierarquica', [
                            'frota_id' => $frotaId, 'trem_id' => $tremId,
                        ]) }}">Todos os carros</a>
                    @endif
                </div>
                <div class="hierarchy-nav-group">
                    @if($carroSelecionado)
                        <a class="btn btn-secondary btn-sm" href="{{ $urlCarro($navegacao['carroProximo']) }}"
                            @if(!$navegacao['carroProximo']) aria-disabled="true" @endif>
                            Carro {{ $navegacao['carroProximo']->codigo ?? 'seguinte' }} ›
                        </a>
                    @endif
                    <a class="btn btn-secondary btn-sm"
                       href="{{ $urlTrem($navegacao['tremProximo']) }}"
                       @if(!$navegacao['tremProximo']) aria-disabled="true" @endif>
                        Trem {{ $navegacao['tremProximo']['trem']->codigo ?? 'seguinte' }} »
                    </a>
                </div>
            </nav>

            <div class="table-wrap">
                <table class="hierarchy-table">
                    <thead>
                        <tr>
                            <th>Eixo</th>
                            <th>Rodeiro instalado</th>
                            <th>Diâmetro LR / LO (mm)</th>
                            <th>Periodicidade do rodeiro (%)</th>
                            <th>Motor instalado</th>
                            <th>Periodicidade do motor (%)</th>
                            <th>Pendências abertas</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($eixos->groupBy('carro_id') as $carroEixos)
                            <tr class="hierarchy-carro-row">
                                <td colspan="8">Carro {{ $carroEixos->first()->carro->codigo }}</td>
                            </tr>
                            @foreach($carroEixos as $eixo)
                                @php
                                    $rodeiro = $eixo->instalacoesRodeiros->first()?->rodeiro;
                                    $motor = $eixo->instalacoesMotores->first()?->motor;
                                    $pendenciasEixo = $pendenciasPorEixo->get($eixo->id, collect());
                                    $pendenciasRodeiro = $rodeiro
                                        ? $pendenciasEixo->filter(fn ($p) => $p->rodeiro_id === $rodeiro->id)
                                        : collect();
                                    $pendenciasMotor = $motor
                                        ? $pendenciasEixo->filter(fn ($p) => $p->motor_id === $motor->id)
                                        : collect();
                                    $menorDiametro = $rodeiro?->menor_diametro;
                                @endphp
                                <tr>
                                    <td><strong>Eixo {{ $eixo->numero }}</strong></td>
                                    <td>
                                        <span class="hierarchy-serial">{{ $rodeiro?->numero_serie ?? 'Sem rodeiro instalado' }}</span>
                                        @if($rodeiro)
                                            <div class="status-note">Status: {{ $statusRotulos[$rodeiro->status] ?? $rodeiro->status }}</div>
                                        @endif
                                    </td>
                                    <td class="{{ $menorDiametro !== null && $menorDiametro <= 742 ? 'hierarchy-value-critical' : ($menorDiametro !== null && $menorDiametro < 745 ? 'hierarchy-value-warning' : '') }}">
                                        {{ $rodeiro?->diametro_lr !== null ? number_format((float) $rodeiro->diametro_lr, 2, ',', '.') : '—' }}
                                        /
                                        {{ $rodeiro?->diametro_lo !== null ? number_format((float) $rodeiro->diametro_lo, 2, ',', '.') : '—' }}
                                    </td>
                                    <td class="{{ $rodeiro?->periodicidade !== null && (float) $rodeiro->periodicidade >= 100 ? 'hierarchy-value-critical' : '' }}">
                                        {{ $rodeiro?->periodicidade !== null ? number_format((float) $rodeiro->periodicidade, 2, ',', '.') . '%' : '—' }}
                                    </td>
                                    <td>
                                        <span class="hierarchy-serial">{{ $motor?->numero_serie ?? 'Sem motor instalado' }}</span>
                                        @if($motor)
                                            <div class="status-note">Status: {{ $statusRotulos[$motor->status] ?? $motor->status }}</div>
                                        @endif
                                    </td>
                                    <td class="{{ $motor?->periodicidade !== null && (float) $motor->periodicidade >= 100 ? 'hierarchy-value-critical' : '' }}">
                                        {{ $motor?->periodicidade !== null ? number_format((float) $motor->periodicidade, 2, ',', '.') . '%' : '—' }}
                                    </td>
                                    <td class="hierarchy-pending">
                                        @if($pendenciasRodeiro->isEmpty() && $pendenciasMotor->isEmpty())
                                            <span class="status-note">Nenhuma pendência aberta</span>
                                        @else
                                            @foreach([['Rodeiro', $pendenciasRodeiro], ['Motor', $pendenciasMotor]] as [$tipo, $lista])
                                                @foreach($lista as $pendencia)
                                                    <div class="hierarchy-pending-entry">
                                                        <span class="hierarchy-situation {{ $pendencia->prioridade }}">
                                                            {{ $prioridadesRotulos[$pendencia->prioridade] ?? ucfirst($pendencia->prioridade) }}
                                                        </span>
                                                        <strong>{{ $tipo }}:</strong>
                                                        {{ $pendencia->motivoRetirada?->descricao ?? $pendencia->descricao }}
                                                    </div>
                                                @endforeach
                                            @endforeach
                                        @endif
                                    </td>
                                    <td class="hierarchy-actions-cell">
                                        <div class="table-actions">
                                            <a class="btn btn-ghost btn-sm" href="{{ route('equipamentos.historico', $eixo) }}">Histórico</a>
                                            @if(auth()->user()->temPerfil('administrador', 'tecnico'))
                                                {{-- Eixo vazio recebe a primeira instalação; ocupado segue pela substituição. --}}
                                                @if($rodeiro)
                                                    <a class="btn btn-secondary btn-sm"
                                                       href="{{ route('equipamentos.movimentacao.create', ['eixo' => $eixo, 'tipo' => 'rodeiro']) }}">Trocar rodeiro</a>
                                                @else
                                                    <a class="btn btn-primary btn-sm"
                                                       href="{{ route('equipamentos.instalacao.create', ['eixo' => $eixo, 'tipo' => 'rodeiro']) }}">Instalar rodeiro</a>
                                                @endif
                                                @if($motor)
                                                    <a class="btn btn-secondary btn-sm"
                                                       href="{{ route('equipamentos.movimentacao.create', ['eixo' => $eixo, 'tipo' => 'motor']) }}">Trocar motor</a>
                                                @else
                                                    <a class="btn btn-primary btn-sm"
                                                       href="{{ route('equipamentos.instalacao.create', ['eixo' => $eixo, 'tipo' => 'motor']) }}">Instalar motor</a>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="8">Não há eixos cadastrados para a seleção.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="status-note">
                São exibidos apenas equipamentos atualmente instalados e suas pendências abertas.
                Condições não informadas aparecem como “—”. Os diâmetros aplicam-se somente aos rodeiros.
            </p>
        @endif
    </section>
</main>
@endsection

@push('scripts')
<script>
    // Melhora a navegação: ao mudar o nível pai, limpa os filtros filhos.
    // Sem JavaScript, o formulário continua funcionando pelo botão Consultar.
    const formConsulta = document.getElementById('consulta-hierarquica');
    const campoFrota = document.getElementById('frota_id');
    const campoTrem = document.getElementById('trem_id');
    const campoCarro = document.getElementById('carro_id');

    campoFrota.addEventListener('change', () => {
        campoTrem.value = '';
        campoCarro.value = '';
        formConsulta.submit();
    });
    campoTrem.addEventListener('change', () => {
        campoCarro.value = '';
        formConsulta.submit();
    });
    campoCarro.addEventListener('change', () => formConsulta.submit());
</script>
@endpush
