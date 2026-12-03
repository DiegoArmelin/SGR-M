@extends('layouts.app')
@section('title', 'Trens — SGR-M')
@section('content')
{{-- A listagem aceita filtros GET, preservados durante a paginação. --}}
<main class="container"><div class="card">
    <div class="page-header">
        <div>
            <h1 class="page-title">Trens</h1>
            <p class="page-subtitle">Trens cadastrados por frota e quantidade de carros.</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="{{ route('frotas.index') }}">Consultar frotas</a>
            {{-- Apenas administradores visualizam o atalho para cadastro; middleware protege a rota. --}}
            @if(auth()->user()->isAdministrador())
                <a class="btn btn-primary" href="{{ route('trens.create') }}">+ Novo trem</a>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert-error">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('trens.index') }}" class="filters-panel">
        <div class="filters-grid">
            <div class="form-group"><label class="form-label" for="frota_id">Frota</label>
                <select class="form-control" id="frota_id" name="frota_id">
                    <option value="">Todas</option>
                    @foreach($frotas as $frota)<option value="{{ $frota->id }}" @selected(($filtros['frota_id'] ?? '') == $frota->id)>{{ $frota->codigo }}</option>@endforeach
                </select></div>
            <div class="form-group"><label class="form-label" for="codigo">Código do trem</label>
                <input class="form-control" id="codigo" name="codigo" maxlength="20" value="{{ $filtros['codigo'] ?? '' }}" placeholder="Ex.: I01"></div>
            <div class="filters-actions">
                <button class="btn-primary" type="submit">Filtrar</button>
                <a class="btn btn-ghost" href="{{ route('trens.index') }}">Limpar</a>
            </div>
        </div>
    </form>

    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Código</th><th>Frota</th><th>Descrição</th><th>Situação</th><th class="num">Carros</th><th>Ações</th></tr></thead>
        <tbody>
            @forelse($trens as $trem)
            <tr>
                <td><strong>{{ $trem->codigo }}</strong></td><td>{{ $trem->frota->codigo }}</td>
                <td>{{ $trem->descricao ?: '—' }}</td>
                <td><span class="badge {{ $trem->ativo ? 'badge-green' : 'badge-gray' }}">{{ $trem->ativo ? 'Ativo' : 'Inativo' }}</span></td>
                <td class="num">{{ $trem->carros_count }}</td>
                <td>@if(auth()->user()->isAdministrador())
                    <div class="table-actions">
                        <a class="btn btn-secondary btn-sm" href="{{ route('trens.edit', $trem) }}">Editar</a>
                        <form method="POST" action="{{ route('trens.destroy', $trem) }}" onsubmit="return confirm('Excluir este trem?');">
                            @csrf @method('DELETE')<button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                        </form>
                    </div>
                @else <span class="muted">—</span> @endif</td>
            </tr>
            @empty<tr><td colspan="6" class="empty">Nenhum trem encontrado.</td></tr>@endforelse
        </tbody>
    </table></div>
    {{ $trens->links() }}
</div></main>
@endsection
