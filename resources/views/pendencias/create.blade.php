@extends('layouts.app')
@section('title', 'Registrar pendência — SGR-M')

@push('styles')
<style>
    .pendencia-filtros { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px; }

    .pendencia-equipamento { padding:20px;background:#f8fbff;border:1px solid #cddff5;border-radius:12px;margin:22px 0; }
    .pendencia-equipamento h2 { font-size:19px;color:#17365d;margin:0 0 8px; }
    .pendencia-equipamento .descricao-contexto { font-size:13px;color:#64748b;margin:0 0 15px; }
    .pendencia-contexto-grid { display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:11px; }
    .pendencia-dado { border:1px solid #e2e8f0;background:#fff;border-radius:9px;padding:12px; }
    .pendencia-dado .rotulo { display:block;font-size:12px;color:#64748b;margin-bottom:4px; }
    .pendencia-dado strong { color:#17365d;font-size:15px;overflow-wrap:anywhere; }
    .pendencia-contexto-critico { color:#b91c1c!important; }
    .pendencia-contexto-alerta { color:#b45309!important; }
    .pendencia-ocorrencias { margin-top:20px; }
    .pendencia-ocorrencias h3 { margin:0 0 10px;color:#17365d;font-size:16px; }
    .pendencia-ocorrencia { background:#fff;border:1px solid #e2e8f0;border-left:4px solid #94a3b8;border-radius:9px;padding:12px;margin-bottom:8px; }
    .pendencia-ocorrencia.critica { border-left-color:#dc2626; }
    .pendencia-ocorrencia.alta { border-left-color:#ea580c; }
    .pendencia-ocorrencia.media { border-left-color:#ca8a04; }
    .pendencia-ocorrencia.baixa { border-left-color:#16a34a; }
    .pendencia-prioridade { font-size:12px;font-weight:800;border-radius:20px;padding:4px 8px;display:inline-block;margin-right:8px;background:#e2e8f0;color:#334155; }
    .pendencia-prioridade.critica { background:#fee2e2;color:#991b1b; }
    .pendencia-prioridade.alta { background:#ffedd5;color:#9a3412; }
    .pendencia-prioridade.media { background:#fef9c3;color:#854d0e; }
    .pendencia-prioridade.baixa { background:#dcfce7;color:#166534; }
    .pendencia-ocorrencia small { display:block;color:#64748b;margin-top:6px; }
    .pendencia-sem-ocorrencias { background:#effaf4;color:#166534;border:1px solid #bbebd0;border-radius:8px;padding:12px;font-size:13px; }
    @media(max-width:680px) { .pendencia-contexto-grid { grid-template-columns:1fr; } }
    @media(max-width:680px) { .pendencia-filtros {grid-template-columns:1fr;} }
</style>
@endpush

@section('content')
<main class="container">
    <section class="card">
        <h1 class="page-title">Registrar pendência técnica</h1>
        <p>Selecione a frota, o trem, o carro e a posição do eixo. O SGR-M identificará automaticamente o rodeiro ou motor instalado.</p>

        @if($errors->any())
            <div class="alert-error">
                <ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- Esta etapa usa GET apenas para navegar pela hierarquia.
             Ao escolher um nível, o JavaScript limpa os níveis dependentes. --}}
        <form id="selecionar-posicao" method="GET" action="{{ route('pendencias.create') }}">
            <div class="pendencia-filtros">
                <div class="form-group">
                    <label class="form-label" for="frota_id">Frota *</label>
                    <select class="form-control" name="frota_id" id="frota_id">
                        <option value="">Selecione</option>
                        @foreach($frotas as $frota)
                            <option value="{{ $frota->id }}" @selected($frotaId == $frota->id)>Frota {{ $frota->codigo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="trem_id">Trem *</label>
                    <select class="form-control" name="trem_id" id="trem_id" @disabled(!$frotaId)>
                        <option value="">Selecione</option>
                        @foreach($trens as $trem)
                            <option value="{{ $trem->id }}" @selected($tremId == $trem->id)>{{ $trem->codigo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="carro_id">Carro *</label>
                    <select class="form-control" name="carro_id" id="carro_id" @disabled(!$tremId)>
                        <option value="">Selecione</option>
                        @foreach($carros as $carro)
                            <option value="{{ $carro->id }}" @selected($carroId == $carro->id)>{{ $carro->codigo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="eixo_id">Eixo (posição) *</label>
                    <select class="form-control" name="eixo_id" id="eixo_id" @disabled(!$carroId)>
                        <option value="">Selecione</option>
                        @foreach($eixos as $eixo)
                            <option value="{{ $eixo->id }}" @selected($eixoId == $eixo->id)>Eixo {{ $eixo->numero }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="tipo">Tipo de equipamento *</label>
                    <select class="form-control" name="tipo" id="tipo">
                        <option value="rodeiro" @selected($tipo === 'rodeiro')>Rodeiro</option>
                        <option value="motor" @selected($tipo === 'motor')>Motor</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn-primary">Consultar posição</button>
            <a class="btn btn-ghost" href="{{ route('pendencias.create') }}">Limpar</a>
        </form>

        @if($eixoSelecionado)
            <section class="pendencia-equipamento" aria-labelledby="contexto-equipamento-titulo">
                <h2 id="contexto-equipamento-titulo">Informações do {{ $tipo === 'rodeiro' ? 'rodeiro' : 'motor' }} selecionado</h2>
                <p class="descricao-contexto">
                    Frota {{ $frotas->firstWhere('id', $frotaId)?->codigo }} →
                    Trem {{ $trens->firstWhere('id', $tremId)?->codigo }} →
                    Carro {{ $carros->firstWhere('id', $carroId)?->codigo }} →
                    Eixo {{ $eixoSelecionado->numero }}
                </p>

                @if($equipamentoInstalado)
                    @php
                        $periodicidade = $equipamentoInstalado->periodicidade;
                        $periodicidadeAlerta = $periodicidade !== null && (float) $periodicidade >= 100;
                        $menorDiametro = $tipo === 'rodeiro' ? $equipamentoInstalado->menor_diametro : null;
                        $diametroCritico = $menorDiametro !== null && $menorDiametro <= 742;
                        $diametroAlerta = $menorDiametro !== null && $menorDiametro < 745;
                        $rotulosPrioridades = ['critica' => 'Crítica', 'alta' => 'Alta', 'media' => 'Média', 'baixa' => 'Baixa'];
                    @endphp
                    <div class="pendencia-contexto-grid">
                        <div class="pendencia-dado">
                            <span class="rotulo">Número de série</span>
                            <strong>{{ $equipamentoInstalado->numero_serie }}</strong>
                        </div>
                        <div class="pendencia-dado">
                            <span class="rotulo">Periodicidade</span>
                            <strong class="{{ $periodicidadeAlerta ? 'pendencia-contexto-critico' : '' }}">
                                {{ $periodicidade !== null ? number_format((float) $periodicidade, 2, ',', '.') . '%' : 'Não informada' }}
                            </strong>
                        </div>
                        <div class="pendencia-dado">
                            <span class="rotulo">Data de instalação</span>
                            <strong>{{ $dataInstalacaoEquipamento?->format('d/m/Y') ?? 'Não informada' }}</strong>
                        </div>
                        @if($tipo === 'rodeiro')
                            <div class="pendencia-dado">
                                <span class="rotulo">Diâmetro LR</span>
                                <strong>{{ $equipamentoInstalado->diametro_lr !== null ? number_format((float) $equipamentoInstalado->diametro_lr, 2, ',', '.') . ' mm' : 'Não informado' }}</strong>
                            </div>
                            <div class="pendencia-dado">
                                <span class="rotulo">Diâmetro LO</span>
                                <strong>{{ $equipamentoInstalado->diametro_lo !== null ? number_format((float) $equipamentoInstalado->diametro_lo, 2, ',', '.') . ' mm' : 'Não informado' }}</strong>
                            </div>
                            <div class="pendencia-dado">
                                <span class="rotulo">Menor diâmetro</span>
                                <strong class="{{ $diametroCritico ? 'pendencia-contexto-critico' : ($diametroAlerta ? 'pendencia-contexto-alerta' : '') }}">
                                    {{ $menorDiametro !== null ? number_format((float) $menorDiametro, 2, ',', '.') . ' mm' : 'Não informado' }}
                                </strong>
                            </div>
                        @endif
                    </div>

                    <div class="pendencia-ocorrencias">
                        <h3>Pendências abertas deste equipamento ({{ $pendenciasExistentes->count() }})</h3>
                        @forelse($pendenciasExistentes as $pendencia)
                            <div class="pendencia-ocorrencia {{ $pendencia->prioridade }}">
                                <span class="pendencia-prioridade {{ $pendencia->prioridade }}">
                                    {{ $rotulosPrioridades[$pendencia->prioridade] ?? ucfirst($pendencia->prioridade) }}
                                </span>
                                <strong>{{ $pendencia->motivoRetirada?->descricao ?? $pendencia->descricao }}</strong>
                                @if($pendencia->observacoes)
                                    <small>Observações: {{ $pendencia->observacoes }}</small>
                                @endif
                                <small>Registrada em {{ $pendencia->created_at?->format('d/m/Y') ?? 'data não informada' }}</small>
                            </div>
                        @empty
                            <p class="pendencia-sem-ocorrencias">Este equipamento não possui pendências abertas nesta posição.</p>
                        @endforelse
                    </div>
                @else
                    <p class="alert-error">Não existe {{ $tipo }} com instalação ativa neste eixo. Não é possível registrar uma pendência nesta posição.</p>
                @endif
            </section>

            @if($equipamentoInstalado)
                    {{ $equipamentoInstalado->numero_serie }}
                    <small>({{ $tipo === 'rodeiro' ? 'rodeiro' : 'motor' }})</small>
                @else
                    <p>Não existe {{ $tipo }} com instalação ativa neste eixo. Não é possível registrar uma pendência nesta posição.</p>
                @endif
            </div>

            @if($equipamentoInstalado)
                {{-- O POST contém os IDs da hierarquia, não o número de série.
                     O controller confere o equipamento instalado novamente. --}}
                <form method="POST" action="{{ route('pendencias.store') }}">
                    @csrf
                    <input type="hidden" name="frota_id" value="{{ $frotaId }}">
                    <input type="hidden" name="trem_id" value="{{ $tremId }}">
                    <input type="hidden" name="carro_id" value="{{ $carroId }}">
                    <input type="hidden" name="eixo_id" value="{{ $eixoId }}">
                    <input type="hidden" name="tipo" value="{{ $tipo }}">
                    {{-- Motivos são carregados do catálogo e filtrados por rodeiro/motor.
                         O serviço confere a validade novamente no servidor. --}}
                    <div class="form-group">
                        <label class="form-label" for="motivo_retirada_id">Motivo / defeito da pendência *</label>
                        <select class="form-control" id="motivo_retirada_id" name="motivo_retirada_id" required>
                            <option value="">Selecione um motivo</option>
                            @foreach($motivos as $motivo)
                                <option value="{{ $motivo->id }}" @selected(old('motivo_retirada_id') == $motivo->id)>
                                    {{ $motivo->descricao }}
                                </option>
                            @endforeach
                        </select>
                        @if($motivos->isEmpty())
                            <small>Não há motivos ativos cadastrados para este tipo de equipamento.</small>
                        @endif
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="observacoes">Observações complementares (opcional)</label>
                        <textarea class="form-control" id="observacoes" name="observacoes" maxlength="2000" rows="3"
                            placeholder="Informações adicionais sobre a ocorrência">{{ old('observacoes') }}</textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="prioridade">Prioridade *</label>
                        <select class="form-control" name="prioridade" id="prioridade" required>
                            <option value="">Selecione</option>
                            @foreach(['critica'=>'Crítica','alta'=>'Alta','media'=>'Média','baixa'=>'Baixa'] as $valor=>$rotulo)
                                <option value="{{ $valor }}" @selected(old('prioridade') === $valor)>{{ $rotulo }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn-primary" type="submit">Registrar pendência</button>
                    <a class="btn btn-secondary" href="{{ route('pendencias.index') }}">Cancelar</a>
                </form>
            @endif
        @else
            <p style="color:#64748b;margin-top:16px;">Complete a seleção da posição para continuar o cadastro.</p>
        @endif
    </section>
</main>
@endsection

@push('scripts')
<script>
    // Navegação progressiva por GET, sem alterar o banco de dados.
    const selecao = document.getElementById('selecionar-posicao');
    const frota = document.getElementById('frota_id');
    const trem = document.getElementById('trem_id');
    const carro = document.getElementById('carro_id');
    const eixo = document.getElementById('eixo_id');
    const tipo = document.getElementById('tipo');

    frota.addEventListener('change', () => {
        trem.value = '';
        carro.value = '';
        eixo.value = '';
        selecao.submit();
    });
    trem.addEventListener('change', () => {
        carro.value = '';
        eixo.value = '';
        selecao.submit();
    });
    carro.addEventListener('change', () => {
        eixo.value = '';
        selecao.submit();
    });
    eixo.addEventListener('change', () => selecao.submit());
    tipo.addEventListener('change', () => selecao.submit());
</script>
@endpush
