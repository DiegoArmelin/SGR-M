@extends('layouts.app')
@section('title', ($trem->exists ? 'Editar trem' : 'Novo trem') . ' — SGR-M')
@section('content')
{{-- Formulário reaproveitado em cadastro e edição, com vínculo obrigatório à frota. --}}
<main class="container"><div class="card">
    <h1 class="page-title">{{ $trem->exists ? 'Editar trem' : 'Cadastrar trem' }}</h1>
    <form method="POST" action="{{ $trem->exists ? route('trens.update', $trem) : route('trens.store') }}">
        {{-- Proteção CSRF e método PUT quando o trem já existe. --}}
        @csrf @if($trem->exists) @method('PUT') @endif
        <div class="form-group">
            <label class="form-label" for="frota_id">Frota *</label>
            <select class="form-control" name="frota_id" id="frota_id" required>
                <option value="">Selecione</option>
                @foreach($frotas as $frota)
                    <option value="{{ $frota->id }}" @selected(old('frota_id', $trem->frota_id) == $frota->id)>
                        {{ $frota->codigo }}{{ !$frota->ativa ? ' (inativa)' : '' }}
                    </option>
                @endforeach
            </select>
            @error('frota_id')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="form-group">
            <label class="form-label" for="codigo">Código *</label>
            <input class="form-control" name="codigo" id="codigo" maxlength="20" required value="{{ old('codigo', $trem->codigo) }}">
            @error('codigo')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="form-group">
            <label class="form-label" for="descricao">Descrição</label>
            <input class="form-control" name="descricao" id="descricao" maxlength="150" value="{{ old('descricao', $trem->descricao) }}">
            @error('descricao')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="form-group">
            {{-- Garante envio de 0 quando a opção de atividade não está marcada. --}}
            <input type="hidden" name="ativo" value="0">
            <label class="form-check"><input type="checkbox" name="ativo" value="1" @checked(old('ativo', $trem->exists ? $trem->ativo : true))> Trem ativo</label>
            @error('ativo')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="form-actions"><button class="btn-primary" type="submit">Salvar</button>
        <a class="btn btn-secondary" href="{{ route('trens.index') }}">Cancelar</a></div>
    </form>
</div>

@if($trem->exists)
    {{-- Carros da composição: cada carro nasce com seus eixos, onde os equipamentos são instalados. --}}
    @php
        $carrosErros = $errors->getBag('carros');
        $proximaPosicao = ($carros->max('posicao') ?? 0) + 1;
    @endphp
    <div class="card" id="carros" style="margin-top:20px">
        <h2 class="form-section-title" style="margin-top:0">Carros do trem {{ $trem->codigo }}</h2>
        @if(session('success_carros'))<div class="alert-success" role="status">{{ session('success_carros') }}</div>@endif
        @if($carrosErros->any())<div class="alert-error">{{ $carrosErros->first() }}</div>@endif

        @if($carros->isEmpty())
            <p class="muted">Este trem ainda não possui carros. Gere a composição completa ou adicione os carros um a um.</p>
        @else
            <div class="table-wrap"><table class="data-table">
                <thead><tr>
                    <th>Posição</th><th>Código</th><th>Descrição</th><th class="num">Eixos</th>
                    <th class="num">Com equipamento</th><th>Ativo</th><th>Ações</th>
                </tr></thead>
                <tbody>
                @foreach($carros as $carro)
                    <tr>
                        <td>{{ $carro->posicao }}</td>
                        <td>
                            <input class="form-control" form="carro-{{ $carro->id }}" name="codigo" maxlength="20" required
                                   value="{{ $carro->codigo }}" aria-label="Código do carro na posição {{ $carro->posicao }}" style="min-width:90px">
                        </td>
                        <td>
                            <input class="form-control" form="carro-{{ $carro->id }}" name="descricao" maxlength="150"
                                   value="{{ $carro->descricao }}" aria-label="Descrição do carro {{ $carro->codigo }}">
                        </td>
                        <td class="num">{{ $carro->eixos_count }}</td>
                        <td class="num">{{ $carro->eixos_ocupados_count }}</td>
                        <td>
                            <input type="hidden" form="carro-{{ $carro->id }}" name="ativo" value="0">
                            <input type="checkbox" form="carro-{{ $carro->id }}" name="ativo" value="1" @checked($carro->ativo)
                                   aria-label="Carro {{ $carro->codigo }} ativo">
                        </td>
                        <td>
                            <div class="table-actions">
                                <form id="carro-{{ $carro->id }}" method="POST" action="{{ route('carros.update', $carro) }}">
                                    @csrf @method('PUT')
                                    <button class="btn btn-secondary btn-sm" type="submit">Salvar</button>
                                </form>
                                {{-- Eixos do carro na consulta hierárquica, onde se instala rodeiro e motor. --}}
                                <a class="btn btn-ghost btn-sm" href="{{ route('equipamentos.hierarquica', ['frota_id' => $trem->frota_id, 'trem_id' => $trem->id, 'carro_id' => $carro->id]) }}">Eixos</a>
                                @if($carro->eixos_ocupados_count === 0)
                                    <form method="POST" action="{{ route('carros.destroy', $carro) }}"
                                          onsubmit="return confirm('Excluir o carro {{ $carro->codigo }} e seus eixos?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif

        <div class="filters-panel" style="margin-top:16px">
            <h3 class="form-section-title" style="margin-top:0">Gerar composição</h3>
            <form method="POST" action="{{ route('carros.gerar', $trem) }}">
                @csrf
                <div class="filters-grid">
                    <div class="form-group">
                        <label class="form-label" for="quantidade">Quantidade de carros</label>
                        <input class="form-control" type="number" name="quantidade" id="quantidade" min="1" max="20" required value="{{ old('quantidade', 6) }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="eixos_por_carro">Eixos por carro</label>
                        <input class="form-control" type="number" name="eixos_por_carro" id="eixos_por_carro" min="1" max="8" required value="{{ old('eixos_por_carro', 4) }}">
                    </div>
                    <div class="filters-actions">
                        <button class="btn-primary" type="submit">Gerar carros</button>
                    </div>
                </div>
                <p class="form-hint" style="margin:0">
                    Cria os carros a partir da posição {{ $proximaPosicao }}, com código {{ $trem->codigo }} + posição
                    (ex.: {{ $trem->codigo . $proximaPosicao }}).
                </p>
            </form>
        </div>

        <div class="filters-panel" style="margin-top:16px">
            <h3 class="form-section-title" style="margin-top:0">Adicionar um carro</h3>
            <form method="POST" action="{{ route('carros.store', $trem) }}">
                @csrf
                <div class="filters-grid">
                    <div class="form-group">
                        <label class="form-label" for="novo_codigo">Código</label>
                        <input class="form-control" name="novo_codigo" id="novo_codigo" maxlength="20"
                               value="{{ old('novo_codigo') }}" placeholder="{{ $trem->codigo . $proximaPosicao }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="novo_descricao">Descrição</label>
                        <input class="form-control" name="novo_descricao" id="novo_descricao" maxlength="150" value="{{ old('novo_descricao') }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="novo_eixos">Eixos</label>
                        <input class="form-control" type="number" name="novo_eixos" id="novo_eixos" min="1" max="8" required value="{{ old('novo_eixos', 4) }}">
                    </div>
                    <div class="filters-actions">
                        <button class="btn-primary" type="submit">+ Adicionar carro</button>
                    </div>
                </div>
                <p class="form-hint" style="margin:0">
                    Entra na posição {{ $proximaPosicao }}. Sem código, usa {{ $trem->codigo . $proximaPosicao }}.
                    Carros com equipamento instalado, histórico ou pendência não podem ser excluídos, apenas desativados.
                    Para colocar rodeiros e motores, clique em <strong>Eixos</strong> no carro e use “Instalar rodeiro” / “Instalar motor”.
                </p>
            </form>
        </div>
    </div>
@endif
</main>
@endsection
