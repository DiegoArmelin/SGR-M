@extends('layouts.app')
@section('title', 'Instalar equipamento — SGR-M')
@section('content')
@php($nomeTipo = $tipo === 'rodeiro' ? 'rodeiro' : 'motor')
<main class="container"><section class="card">
    <h1 class="page-title">Instalação de {{ $nomeTipo }}</h1>
    <p><strong>Frota {{ $eixo->carro->trem->frota->codigo }}</strong> → Trem {{ $eixo->carro->trem->codigo }} → Carro {{ $eixo->carro->codigo }} → Eixo {{ $eixo->numero }}</p>
    @if($errors->any())<div class="alert-error"><strong>Verifique os dados:</strong>
        <ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul></div>@endif

    @if($atual)
        {{-- Eixo ocupado: a troca exige motivo de retirada, então segue pela substituição. --}}
        <div class="alert-error">
            Este eixo já possui o {{ $nomeTipo }} {{ $atual->numero_serie }} instalado.
            <a href="{{ route('equipamentos.movimentacao.create', ['eixo' => $eixo, 'tipo' => $tipo]) }}">Fazer a substituição</a>.
        </div>
    @elseif(!$eixo->ativo || !$eixo->carro->ativo)
        <div class="alert-error">Este eixo ou carro está inativo. Ative-o na edição do trem antes de instalar.</div>
    @else
        <p class="muted">Eixo sem {{ $nomeTipo }} instalado. Escolha um {{ $nomeTipo }} em estoque; ele passará a constar como instalado nesta posição.</p>
        <form action="{{ route('equipamentos.instalacao.store', ['eixo' => $eixo, 'tipo' => $tipo]) }}" method="POST">
            @csrf
            <div class="form-group">
                <label class="form-label" for="numero_serie_estoque">Selecionar {{ $nomeTipo }} em estoque</label>
                <select class="form-control" id="numero_serie_estoque" name="numero_serie_estoque">
                    <option value="">Selecione um número de série</option>
                    @foreach($equipamentosEstoque as $serie)
                        <option value="{{ $serie }}" @selected(old('numero_serie_estoque') === $serie)>{{ $serie }}</option>
                    @endforeach
                </select>
                <small class="form-hint">{{ $equipamentosEstoque->count() }} equipamento(s) com status <strong>estoque</strong>.</small>
            </div>
            {{-- Se preenchido, prevalece sobre a lista; a disponibilidade é verificada no servidor. --}}
            <div class="form-group">
                <label class="form-label" for="numero_serie_entrada">Ou digite o número de série manualmente</label>
                <input class="form-control" id="numero_serie_entrada" name="numero_serie_entrada"
                       value="{{ old('numero_serie_entrada') }}" maxlength="50"
                       placeholder="{{ $tipo === 'rodeiro' ? 'Ex.: RD-SIM-0123456' : 'Ex.: MT-SIM-0123456' }}">
                <small class="form-hint">É necessário preencher ao menos uma das duas opções.</small>
            </div>
            <div class="form-group">
                <label class="form-label" for="data_instalacao">Data da instalação *</label>
                <input class="form-control" type="date" id="data_instalacao" name="data_instalacao"
                       value="{{ old('data_instalacao', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="observacoes">Observações (opcional)</label>
                <textarea class="form-control" id="observacoes" name="observacoes" maxlength="1000" rows="3">{{ old('observacoes') }}</textarea>
            </div>
            <button class="btn-primary" type="submit">Confirmar instalação</button>
        </form>
    @endif
    <div class="form-actions" style="margin-top:16px">
        <a class="btn btn-secondary" href="{{ route('equipamentos.hierarquica', ['frota_id' => $eixo->carro->trem->frota_id, 'trem_id' => $eixo->carro->trem_id, 'carro_id' => $eixo->carro_id]) }}">‹ Voltar à consulta hierárquica</a>
    </div>
</section></main>
@endsection
