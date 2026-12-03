@php
    $maxMes = max(1, ...array_map(fn ($mes) => max($mes['rodeiro'], $mes['motor']), $dados['meses']));
    $maxFrota = max(1, ...array_map(fn ($v) => $v['rodeiro']+$v['motor'], array_values($dados['frotas'] ?: [['rodeiro'=>0,'motor'=>0]])));
    $cores = ['#2563eb','#ea580c','#16a34a','#7c3aed','#dc2626','#0891b2','#ca8a04','#64748b','#be185d','#0f766e'];
    $tiposGrafico = $dados['tipos'] ?? ['rodeiro', 'motor'];
    $anual = ($dados['agrupamento'] ?? 'mes') === 'ano';
    $periodoInicio = \Carbon\Carbon::parse($dados['periodo_grafico'][0]);
    $periodoFim = \Carbon\Carbon::parse($dados['periodo_grafico'][1]);
    $tituloPeriodo = !($dados['periodo_filtrado'] ?? false)
        ? 'últimos seis meses'
        : $periodoInicio->format('m/Y') . ' a ' . $periodoFim->format('m/Y');
    $densa = count($dados['meses']) > 12;
@endphp

<section class="hg-section">
    <h2>Substituições {{ $anual ? 'anuais' : 'mensais' }} — {{ $tituloPeriodo }}</h2>
    <p class="hg-muted">
        Agrupamento pela data de retirada{{ $anual ? ', por ano (período superior a 24 meses)' : '' }}; todos os filtros são aplicados em conjunto.
        @unless($dados['periodo_filtrado'] ?? false) Informe uma data inicial e/ou final para alterar o período do gráfico. @endunless
    </p>
    <div class="hg-legend">
        @if(in_array('rodeiro', $tiposGrafico))<span><b class="hg-dot" style="background:#2563eb"></b> Rodeiros</span>@endif
        @if(in_array('motor', $tiposGrafico))<span><b class="hg-dot" style="background:#ea580c"></b> Motores</span>@endif
    </div>
    <div class="hg-bars {{ $densa ? 'hg-bars-densa' : '' }}" role="img" aria-label="Gráfico de barras de substituições por {{ $anual ? 'ano' : 'mês' }}">
        @foreach($dados['meses'] as $mes)
            <div class="hg-bar-group">
                <div class="hg-bar-columns">
                    @if(in_array('rodeiro', $tiposGrafico))
                        <div class="hg-bar hg-rod" style="height:{{ round(100*$mes['rodeiro']/$maxMes,1) }}%" title="{{ $mes['rodeiro'] }} rodeiros — {{ $mes['rotulo'] }}"></div>
                    @endif
                    @if(in_array('motor', $tiposGrafico))
                        <div class="hg-bar hg-mot" style="height:{{ round(100*$mes['motor']/$maxMes,1) }}%" title="{{ $mes['motor'] }} motores — {{ $mes['rotulo'] }}"></div>
                    @endif
                </div>
                <div class="hg-bar-label">{{ $mes['rotulo'] }}</div>
                <div class="hg-muted">{{ count($tiposGrafico) === 2 ? $mes['rodeiro'] . ' / ' . $mes['motor'] : $mes[$tiposGrafico[0]] }}</div>
            </div>
        @endforeach
    </div>
    <p class="hg-muted">@if(count($tiposGrafico) === 2) Rodeiros / motores, respectivamente. @endif {{ $anual ? 'Anos' : 'Meses' }} sem ocorrências permanecem visíveis.</p>
</section>

<section class="hg-section">
    <h2>Motivos das substituições — {{ count($tiposGrafico) === 2 ? 'Rodeiros e Motores' : ($tiposGrafico[0] === 'rodeiro' ? 'Rodeiros' : 'Motores') }}</h2>
    <p class="hg-muted">Distribuição individual por tipo, respeitando os filtros aplicados. Um motivo selecionado de rodeiro pode deixar a rosca de motores sem registros.</p>
    <div class="hg-donuts-two" @if(count($tiposGrafico) === 1) style="grid-template-columns:minmax(0,560px)" @endif>
        @foreach(['rodeiro'=>'Rodeiros','motor'=>'Motores'] as $tipo=>$titulo)
            @continue(!in_array($tipo, $tiposGrafico))
            @php
                $motivosTipo = $dados['motivos'][$tipo] ?? [];
                $totalTipo = array_sum($motivosTipo);
                $acumulado = 0;
            @endphp
            <div class="hg-donut-card">
                <h3>{{ $titulo }}</h3>
                <div class="hg-donut-single">
                    <svg viewBox="0 0 240 240" class="hg-donut" role="img" aria-label="Gráfico de rosca dos motivos de {{ strtolower($titulo) }}">
                        <circle cx="120" cy="120" r="78" stroke="#e2e8f0" stroke-width="34" fill="none"/>
                        @foreach($motivosTipo as $motivo=>$quantidade)
                            @php
                                $parte = $totalTipo > 0 ? 100*$quantidade/$totalTipo : 0;
                                $cor = $cores[$loop->index % count($cores)];
                            @endphp
                            <circle cx="120" cy="120" r="78" fill="none" stroke="{{ $cor }}" stroke-width="34"
                                stroke-dasharray="{{ round($parte*4.90088,3) }} {{ round((100-$parte)*4.90088,3) }}"
                                stroke-dashoffset="{{ round(-$acumulado*4.90088,3) }}"
                                transform="rotate(-90 120 120)">
                                <title>{{ $motivo }}: {{ $quantidade }} ({{ number_format($parte,1,',','.') }}%)</title>
                            </circle>
                            @php $acumulado += $parte; @endphp
                        @endforeach
                        <text x="120" y="113" text-anchor="middle" font-size="26" font-weight="700" fill="#17365d">{{ $totalTipo }}</text>
                        <text x="120" y="132" text-anchor="middle" font-size="12" fill="#475569">substituições</text>
                    </svg>
                    <div class="hg-motivos">
                        @forelse($motivosTipo as $motivo=>$quantidade)
                            <div class="hg-motivo-item">
                                <span class="hg-dot" style="background:{{ $cores[$loop->index % count($cores)] }}"></span>
                                <span>{{ $motivo }}</span>
                                <strong>{{ $quantidade }} · {{ number_format(100*$quantidade/max(1,$totalTipo),1,',','.') }}%</strong>
                            </div>
                        @empty
                            <p class="hg-muted">Nenhuma substituição deste tipo no período.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</section>

<section class="hg-section">
    <h2>Substituições por frota</h2>
    <p class="hg-muted">Comparativo de rodeiros e motores retirados por frota, dentro do período filtrado.</p>
    <div class="hg-frotas">
        @forelse($dados['frotas'] as $codigo => $quantidades)
            <div class="hg-frota-row">
                <strong>Frota {{ $codigo }}</strong>
                <div class="hg-frota-tracks">
                    @if(in_array('rodeiro', $tiposGrafico))
                    <div class="hg-track-row">
                        <small>Rodeiros · {{ $quantidades['rodeiro'] }}</small>
                        <div class="hg-track"><div style="width:{{ round(100*$quantidades['rodeiro']/$maxFrota,1) }}%;background:#2563eb"></div></div>
                    </div>
                    @endif
                    @if(in_array('motor', $tiposGrafico))
                    <div class="hg-track-row">
                        <small>Motores · {{ $quantidades['motor'] }}</small>
                        <div class="hg-track"><div style="width:{{ round(100*$quantidades['motor']/$maxFrota,1) }}%;background:#ea580c"></div></div>
                    </div>
                    @endif
                </div>
            </div>
        @empty
            <p>Nenhuma frota apresenta substituições com esses filtros.</p>
        @endforelse
    </div>
</section>