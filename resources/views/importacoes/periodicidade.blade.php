@extends('layouts.app')
@section('title', 'Importar condições dos rodeiros — SGR-M')
@push('styles')
<style>
    .import-summary { display:flex;gap:12px;flex-wrap:wrap;margin:22px 0; }
    .import-metric { border:1px solid #e2e8f0;border-radius:8px;padding:12px 17px;min-width:145px;flex:1; }
    .import-metric strong { display:block;font-size:23px;color:#17365d; }
    .import-metric span { color:#64748b;font-size:13px; }
    .import-toolbar { display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:16px 0; }
    .import-scroll { max-height:540px;overflow:auto;border:1px solid #e2e8f0;border-radius:8px; }
    .import-table { border-collapse:collapse;width:100%;min-width:1050px;text-align:left;font-size:13px; }
    .import-table th { position:sticky;top:0;background:#eaf0f7;color:#17365d;z-index:1; }
    .import-table th,.import-table td { padding:10px;border-bottom:1px solid #e2e8f0;vertical-align:top; }
    .import-table tr.ignored-row { background:#fff7ed; }
    .import-status { display:inline-block;border-radius:999px;padding:4px 9px;font-weight:bold;font-size:12px; }
    .import-status.ok { color:#166534;background:#dcfce7; }
    .import-status.skip { color:#9a3412;background:#ffedd5; }
    .import-export { display:inline-block;padding:10px 14px;border-radius:6px;color:white;background:#17365d;text-decoration:none;font-size:14px; }
    .import-muted { color:#64748b;font-size:12px; }
</style>
@endpush
@section('content')
<main class="container">
    <section class="card">
        <h1 class="page-title">Importação de condições de rodeiros e motores</h1>
        <p>Atualize <strong>diâmetros LR/LO e periodicidade dos rodeiros</strong>, além da <strong>periodicidade dos motores</strong>, no mesmo arquivo. A data é comparada separadamente para cada equipamento.</p>

        @if(session('success'))
            <p role="status" style="padding:12px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;color:#166534">
                {{ session('success') }}
            </p>
        @endif
        @if(session('aviso'))
            <div class="alert-info" role="status">{{ session('aviso') }}</div>
        @endif
        @if($errors->any())
            <div class="alert-error">
                <strong>Nenhuma atualização foi aplicada.</strong>
                <ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul>
            </div>
        @endif

        <h2>Estrutura do CSV</h2>
        <p>Use codificação UTF-8 e as onze colunas abaixo, separadas por ponto e vírgula. A data pode ter o formato <code>AAAA-MM-DD HH:MM:SS</code> ou <code>DD/MM/AAAA HH:MM</code>, que é como o Excel salva as datas.</p>
        <pre style="padding:14px;background:#f1f5f9;border-radius:6px;overflow-x:auto;font-size:12px">frota;trem;carro;posicao;serie_rodeiro;diametro_lr;diametro_lo;periodicidade;serie_motor;periodicidade_motor;data_atualizacao
I;I01;I011;1;RD-SIM-0112648;829.10;829.50;95.50;MT-SIM-0112648;102.00;2026-11-23 12:00:00</pre>

        <p><strong>Regras de importação:</strong> o sistema confirma que a frota, o trem, o carro e o eixo existem e que as séries correspondem ao rodeiro e motor instalados naquela posição. Cada equipamento recebe seus próprios dados somente quando a data do CSV for mais recente que sua última atualização. Campos de condição vazios mantêm o valor atual. Divergências são registradas por tipo.</p>
        <p>Se existir cabeçalho incorreto, uma série desconhecida, uma posição inexistente ou valor inválido, a importação inteira será recusada. O limite é de 2 MB e 10.000 linhas por arquivo.</p>

        {{-- Downloads do arquivo modelo no formato exato aceito pela importação. --}}
        <div class="filters-panel" id="modelo-csv">
            <h2 class="form-section-title" style="margin-top:0">Baixar arquivo modelo</h2>
            <p class="import-muted" style="margin-top:-6px">
                Os modelos já vêm com as séries dos equipamentos instalados em cada posição e as condições atuais.
                Ajuste os valores medidos, mantenha a data de atualização mais recente que a última medição e importe o arquivo abaixo.
            </p>
            <div class="import-toolbar" style="margin-top:6px">
                <a class="btn btn-secondary" href="{{ route('importacoes.periodicidade.modelo', ['modelo' => 'exemplo']) }}">
                    ⬇ Modelo de exemplo (1 linha)
                </a>
                <span class="import-muted">Cabeçalho e uma linha válida, útil para conhecer o formato.</span>
            </div>
            <form method="GET" action="{{ route('importacoes.periodicidade.modelo') }}" data-localizacao>
                <input type="hidden" name="modelo" value="preenchido">
                <div class="filters-grid">
                    @include('partials.filtro-localizacao')
                    <div class="filters-actions">
                        <button class="btn-primary" type="submit">⬇ Baixar planilha preenchida</button>
                    </div>
                </div>
                <p class="import-muted" style="margin:0 0 12px">
                    Sem filtros, inclui todas as posições com rodeiro e motor instalados. Campos de condição vazios (equipamentos ainda sem medição) mantêm o valor atual na importação.
                    Arquivo separado por ponto e vírgula, em UTF-8, pronto para abrir no Excel: as células vêm como texto, então a data e os decimais
                    aparecem exatamente no formato aceito. A data também pode ser digitada no Excel normalmente (ex.: <code>04/12/2026 10:00</code>); depois salve como CSV.
                </p>
            </form>
        </div>

        @if($relatorio)
            {{-- Detalhes persistem no cache temporário para evitar cookie de sessão grande. --}}
            <div id="relatorio-importacao">
                <h2>Resultado detalhado da última importação</h2>
                <div class="import-summary">
                    <div class="import-metric"><strong>{{ $relatorio['rodeiros_atualizados'] ?? 0 }}</strong><span>Rodeiros atualizados</span></div>
                    <div class="import-metric"><strong>{{ $relatorio['motores_atualizados'] ?? 0 }}</strong><span>Motores atualizados</span></div>
                    <div class="import-metric"><strong>{{ $relatorio['linhas'] }}</strong><span>Linhas processadas</span></div>
                    <div class="import-metric"><strong>{{ $relatorio['atualizados'] }}</strong><span>Atualizados</span></div>
                    <div class="import-metric"><strong>{{ $relatorio['ignorados_data'] }}</strong><span>Ignorados por data</span></div>
                    <div class="import-metric"><strong>{{ $relatorio['ignorados_posicao'] }}</strong><span>Ignorados por posição/série</span></div>
                </div>

                <div class="import-toolbar">
                    <div>
                        <label class="form-label" for="filtro-resultado">Mostrar registros</label>
                        <select class="form-control" id="filtro-resultado">
                            <option value="todos">Todos</option>
                            <option value="ignorado">Apenas ignorados</option>
                            <option value="atualizado">Apenas atualizados</option>
                        </select>
                    </div>
                    <a class="import-export" href="{{ route('importacoes.periodicidade.exportar') }}">
                        Exportar relatório CSV
                    </a>
                    <span class="import-muted" id="quantidade-visivel" aria-live="polite"></span>
                </div>

                <div class="import-scroll">
                    <table class="import-table">
                        <thead>
                            <tr>
                                <th>Linha</th>
                                <th>Frota</th>
                                <th>Trem</th>
                                <th>Carro–posição</th>
                                <th>Série do rodeiro</th>
                                <th>LR / LO (mm)</th>
                                <th>Periodicidade</th>
                                <th>Série do motor</th>
                                <th>Periodicidade motor</th>
                                <th>Data CSV</th>
                                <th>Resultado rodeiro</th>
                                <th>Motivo rodeiro</th>
                                <th>Resultado motor</th>
                                <th>Motivo motor</th>
                            </tr>
                        </thead>
                        <tbody id="resultado-linhas">
                            @foreach($relatorio['detalhes'] as $item)
                                <tr data-status="{{ $item['status'] }}" class="{{ $item['status'] === 'ignorado' ? 'ignored-row' : '' }}">
                                    <td>{{ $item['linha'] }}</td>
                                    <td>{{ $item['frota'] }}</td>
                                    <td>{{ $item['trem'] }}</td>
                                    <td>{{ $item['carro'] }}-{{ $item['posicao'] }}</td>
                                    <td>{{ $item['serie_rodeiro'] }}</td>
                                    <td>{{ $item['diametro_lr'] ?? '—' }} / {{ $item['diametro_lo'] ?? '—' }}</td>
                                    <td>{{ isset($item['periodicidade']) ? $item['periodicidade'] . '%' : '—' }}</td>
                                    <td>{{ $item['serie_motor'] ?? '—' }}</td>
                                    <td>{{ isset($item['periodicidade_motor']) ? $item['periodicidade_motor'] . '%' : '—' }}</td>
                                    <td>{{ $item['data_atualizacao'] }}</td>
                                    @foreach(['rodeiro','motor'] as $equipamentoTipo)
                                        @php $atualizado = ($item['status_' . $equipamentoTipo] ?? '') === 'atualizado'; @endphp
                                        <td><span class="import-status {{ $atualizado ? 'ok' : 'skip' }}">{{ $atualizado ? 'Atualizado' : 'Ignorado' }}</span></td>
                                        <td>{{ $item['motivo_' . $equipamentoTipo] ?? '—' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="import-muted">Relatório disponível durante duas horas no cache do sistema, vinculado a esta sessão. O CSV exportado contém todas as linhas, mesmo quando um filtro está selecionado.</p>
            </div>
        @endif

        <form action="{{ route('importacoes.periodicidade.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="form-group">
                <label class="form-label" for="arquivo">Arquivo CSV *</label>
                <input class="form-control" id="arquivo" type="file" name="arquivo" accept=".csv,.txt,text/csv" required>
            </div>
            <button class="btn-primary" type="submit" onclick="return confirm('Importar dados? Somente registros com datas mais recentes serão atualizados.');">
                Importar dados de rodeiros e motores
            </button>
        </form>
    </section>
</main>
@endsection

@push('scripts')
<script>
    // A filtragem atua apenas na apresentação: não refaz a importação.
    const filtroResultado = document.getElementById('filtro-resultado');
    if (filtroResultado) {
        const linhas = Array.from(document.querySelectorAll('#resultado-linhas tr'));
        const contador = document.getElementById('quantidade-visivel');
        const atualizar = () => {
            let visiveis = 0;
            const filtro = filtroResultado.value;
            for (const linha of linhas) {
                const mostrar = filtro === 'todos' || linha.dataset.status === filtro;
                linha.hidden = !mostrar;
                // O atributo hidden precisa ser aplicado ao display da linha,
                // respeitando o CSS default do navegador.
                linha.style.display = mostrar ? '' : 'none';
                if (mostrar) visiveis++;
            }
            contador.textContent = visiveis + ' de ' + linhas.length + ' registro(s) exibido(s)';
        };
        filtroResultado.addEventListener('change', atualizar);
        atualizar();
    }
</script>
@endpush
