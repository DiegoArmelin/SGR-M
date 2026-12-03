@extends('layouts.app')
@section('title', 'Editar pendência — SGR-M')

@section('content')
@php
    $eixo = $pendencia->eixo;
    $serie = $pendencia->rodeiro?->numero_serie ?? $pendencia->motor?->numero_serie ?? '—';
    $rotulosPrioridade = ['critica' => 'Crítica', 'alta' => 'Alta', 'media' => 'Média', 'baixa' => 'Baixa'];
    // Preserva os filtros da listagem de origem ao salvar ou cancelar.
    $anterior = url()->previous();
    $retorno = old('retorno', str_starts_with($anterior, route('pendencias.index')) ? $anterior : route('pendencias.index'));
@endphp
<main class="container"><section class="card">
    <p class="breadcrumb">
        <a href="{{ $retorno }}">‹ Pendências</a> / <strong>Editar pendência #{{ $pendencia->id }}</strong>
    </p>
    <h1 class="page-title">Editar pendência técnica</h1>
    <p class="page-subtitle">Altere o motivo, a prioridade ou as observações. A posição e o equipamento não mudam, para manter a rastreabilidade da ocorrência.</p>

    @if($errors->any())
        <div class="alert-error"><strong>Verifique os dados informados:</strong>
            <ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul></div>
    @endif

    <h2 class="form-section-title">Ocorrência</h2>
    <div class="form-grid">
        <div class="form-group">
            <label class="form-label">Posição</label>
            <input class="form-control" disabled
                value="{{ $eixo ? 'Frota ' . $eixo->carro->trem->frota->codigo . ' · Trem ' . $eixo->carro->trem->codigo . ' · ' . $eixo->carro->codigo . '-' . $eixo->numero : 'Não registrada' }}">
        </div>
        <div class="form-group">
            <label class="form-label">Equipamento</label>
            <input class="form-control" disabled value="{{ ucfirst($tipo) }} {{ $serie }}">
        </div>
        <div class="form-group span-2">
            <span class="form-hint" style="margin-top:0">
                Registrada em {{ $pendencia->created_at?->format('d/m/Y H:i') }}
                @if($pendencia->autor) por {{ $pendencia->autor->name }} @endif
                @if($pendencia->updated_at && $pendencia->created_at && $pendencia->updated_at->gt($pendencia->created_at))
                    · última alteração em {{ $pendencia->updated_at->format('d/m/Y H:i') }}
                @endif
            </span>
        </div>
    </div>

    <form method="POST" action="{{ route('pendencias.update', $pendencia) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="retorno" value="{{ $retorno }}">

        <h2 class="form-section-title">Dados editáveis</h2>
        <div class="form-grid">
            <div class="form-group">
                <label class="form-label" for="motivo_retirada_id">Motivo / defeito *</label>
                <select class="form-control" id="motivo_retirada_id" name="motivo_retirada_id" required>
                    <option value="">Selecione um motivo</option>
                    @foreach($motivos as $motivo)
                        <option value="{{ $motivo->id }}" @selected(old('motivo_retirada_id', $pendencia->motivo_retirada_id) == $motivo->id)>
                            {{ $motivo->descricao }}{{ !$motivo->ativo ? ' (inativo)' : '' }}
                        </option>
                    @endforeach
                </select>
                @if(!$pendencia->motivo_retirada_id && $pendencia->descricao)
                    <span class="form-hint">Registro antigo sem motivo do catálogo. Descrição original: “{{ $pendencia->descricao }}”.</span>
                @endif
                @error('motivo_retirada_id')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-group">
                <label class="form-label" for="prioridade">Prioridade *</label>
                <select class="form-control" id="prioridade" name="prioridade" required>
                    @foreach($rotulosPrioridade as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected(old('prioridade', $pendencia->prioridade) === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
                @error('prioridade')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-group span-2">
                <label class="form-label" for="observacoes">Observações complementares</label>
                <textarea class="form-control" id="observacoes" name="observacoes" rows="4" maxlength="2000"
                    placeholder="Informações adicionais sobre a ocorrência">{{ old('observacoes', $pendencia->observacoes) }}</textarea>
                @error('observacoes')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="form-actions">
            <button class="btn-primary" type="submit">Salvar alterações</button>
            <a class="btn btn-secondary" href="{{ $retorno }}">Cancelar</a>
        </div>
    </form>
</section></main>
@endsection
