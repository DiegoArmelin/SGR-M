@extends('layouts.app')
@php
    $rotuloTipo = $tipo === 'rodeiro' ? 'rodeiro' : 'motor';
    $editando = $equipamento->exists;
    $statusRotulos = ['estoque' => 'Em estoque', 'instalado' => 'Instalado', 'em_manutencao' => 'Em manutenção', 'inativo' => 'Inativo'];
    $numero = fn ($valor) => $valor !== null ? number_format((float) $valor, 2, '.', '') : '';
@endphp
@section('title', ($editando ? 'Editar ' : 'Cadastrar ') . $rotuloTipo . ' — SGR-M')
@section('content')
{{-- Formulário único de cadastro/edição de rodeiros e motores (somente administrador). --}}
<main class="container"><div class="card">
    <p class="breadcrumb">
        <a href="{{ route('equipamentos.index', ['tipo' => $tipo]) }}">‹ Equipamentos</a>
        / <strong>{{ $editando ? 'Editar ' . $rotuloTipo . ' ' . $equipamento->numero_serie : 'Novo ' . $rotuloTipo }}</strong>
    </p>
    <h1 class="page-title">{{ $editando ? 'Atualizar ' . $rotuloTipo : 'Cadastrar equipamento' }}</h1>
    <p class="page-subtitle">
        @if($editando)
            Atualize a identificação, a situação e as condições do {{ $rotuloTipo }}.
        @else
            Cadastre um novo rodeiro ou motor. Equipamentos novos entram como <strong>em estoque</strong> e podem ser instalados pela movimentação.
        @endif
    </p>

    @if($errors->any())
        <div class="alert-error"><strong>Verifique os dados informados:</strong>
            <ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul></div>
    @endif

    <form method="POST" action="{{ $editando ? route('equipamentos.update', ['tipo' => $tipo, 'id' => $equipamento->id]) : route('equipamentos.store') }}">
        @csrf
        @if($editando) @method('PUT') @endif

        <h2 class="form-section-title">Identificação</h2>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="tipo">Tipo de equipamento *</label>
                @if($editando)
                    <input class="form-control" id="tipo" value="{{ ucfirst($rotuloTipo) }}" disabled>
                @else
                    <select class="form-control" id="tipo" name="tipo" required>
                        <option value="rodeiro" @selected(old('tipo', $tipo) === 'rodeiro')>Rodeiro</option>
                        <option value="motor" @selected(old('tipo', $tipo) === 'motor')>Motor</option>
                    </select>
                @endif
            </div>
            <div class="form-group">
                <label class="form-label" for="numero_serie">Número de série *</label>
                <input class="form-control" id="numero_serie" name="numero_serie" maxlength="50" required
                       value="{{ old('numero_serie', $equipamento->numero_serie) }}" placeholder="Ex.: RD-0001234" autocomplete="off">
                <span class="form-hint">Único por tipo. Gravado em letras maiúsculas.</span>
                @error('numero_serie')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="status">Situação cadastral *</label>
                @if($instalado)
                    <input class="form-control" id="status" value="Instalado" disabled>
                    <span class="form-hint">Equipamento instalado em um eixo: a situação só muda pela substituição (movimentação).</span>
                @else
                    <select class="form-control" id="status" name="status" required>
                        @foreach(\App\Http\Controllers\EquipamentoController::STATUS_EDITAVEIS as $valor => $rotulo)
                            <option value="{{ $valor }}" @selected(old('status', $equipamento->status ?? 'estoque') === $valor)>{{ $rotulo }}</option>
                        @endforeach
                    </select>
                    <span class="form-hint">“Instalado” é atribuído automaticamente ao instalar o equipamento em um eixo.</span>
                @endif
                @error('status')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <h2 class="form-section-title">Condições</h2>
        <div class="form-grid">
            <div class="form-group campo-rodeiro">
                <label class="form-label" for="diametro_lr">Diâmetro LR (mm)</label>
                <input class="form-control" type="number" step="0.01" min="0" max="9999.99" id="diametro_lr" name="diametro_lr"
                       value="{{ old('diametro_lr', $numero($equipamento->diametro_lr ?? null)) }}" placeholder="Ex.: 760.50">
                @error('diametro_lr')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-group campo-rodeiro">
                <label class="form-label" for="diametro_lo">Diâmetro LO (mm)</label>
                <input class="form-control" type="number" step="0.01" min="0" max="9999.99" id="diametro_lo" name="diametro_lo"
                       value="{{ old('diametro_lo', $numero($equipamento->diametro_lo ?? null)) }}" placeholder="Ex.: 761.00">
                @error('diametro_lo')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="periodicidade">Periodicidade (%)</label>
                <input class="form-control" type="number" step="0.01" min="0" max="999.99" id="periodicidade" name="periodicidade"
                       value="{{ old('periodicidade', $numero($equipamento->periodicidade)) }}" placeholder="Ex.: 95.50">
                <span class="form-hint">Acima de 100% indica periodicidade vencida.</span>
                @error('periodicidade')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="data_atualizacao_condicao">Data da condição</label>
                <input class="form-control" type="datetime-local" id="data_atualizacao_condicao" name="data_atualizacao_condicao"
                       max="{{ now()->format('Y-m-d\TH:i') }}"
                       value="{{ old('data_atualizacao_condicao', $equipamento->data_atualizacao_condicao?->format('Y-m-d\TH:i')) }}">
                <span class="form-hint">Se ficar em branco e alguma medição mudar, será usada a data/hora atual.</span>
                @error('data_atualizacao_condicao')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-group span-2">
                <label class="form-label" for="observacoes">Observações</label>
                <textarea class="form-control" id="observacoes" name="observacoes" rows="3" maxlength="2000">{{ old('observacoes', $equipamento->observacoes) }}</textarea>
                @error('observacoes')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="form-actions">
            <button class="btn-primary" type="submit">{{ $editando ? 'Salvar alterações' : 'Cadastrar equipamento' }}</button>
            <a class="btn btn-secondary" href="{{ route('equipamentos.index', ['tipo' => $tipo]) }}">Cancelar</a>
        </div>
    </form>
</div></main>
@endsection

@push('scripts')
<script>
    // Motores não possuem diâmetros: oculta os campos ao trocar o tipo no cadastro.
    (() => {
        const tipo = document.querySelector('select#tipo');
        const campos = document.querySelectorAll('.campo-rodeiro');
        const aplicar = (valor) => campos.forEach(campo => {
            campo.hidden = valor === 'motor';
            campo.querySelectorAll('input').forEach(input => input.disabled = valor === 'motor');
        });
        aplicar(tipo ? tipo.value : @json($tipo));
        if (tipo) tipo.addEventListener('change', () => aplicar(tipo.value));
    })();
</script>
@endpush
