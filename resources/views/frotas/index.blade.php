@extends('layouts.app')
@section('title', 'Frotas — SGR-M')
@section('content')
{{-- Listagem de frotas: consulta permitida a todos os perfis autenticados. --}}
<main class="container"><div class="card">
    <div class="page-header">
        <div>
            <h1 class="page-title">Frotas</h1>
            <p class="page-subtitle">Frotas cadastradas e quantidade de trens vinculados.</p>
        </div>
        <div class="page-actions">
            <a class="btn btn-secondary" href="{{ route('trens.index') }}">Consultar trens</a>
            {{-- A interface oculta ações administrativas; a rota também exige perfil administrador. --}}
            @if(auth()->user()->isAdministrador())
                <a class="btn btn-primary" href="{{ route('frotas.create') }}">+ Nova frota</a>
            @endif
        </div>
    </div>

    @if(session('success'))<div class="alert-success" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert-error">{{ $errors->first() }}</div>@endif

    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Código</th><th>Descrição</th><th>Situação</th><th class="num">Trens</th><th>Ações</th></tr></thead>
        <tbody>
        @forelse($frotas as $frota)
        <tr>
            <td><strong>{{ $frota->codigo }}</strong></td>
            <td>{{ $frota->descricao ?: '—' }}</td>
            <td><span class="badge {{ $frota->ativa ? 'badge-green' : 'badge-gray' }}">{{ $frota->ativa ? 'Ativa' : 'Inativa' }}</span></td>
            <td class="num">{{ $frota->trens_count }}</td>
            <td>
                @if(auth()->user()->isAdministrador())
                    <div class="table-actions">
                        <a class="btn btn-secondary btn-sm" href="{{ route('frotas.edit', $frota) }}">Editar</a>
                        <form method="POST" action="{{ route('frotas.destroy', $frota) }}" onsubmit="return confirm('Excluir esta frota?');">
                            @csrf @method('DELETE')
                            <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                        </form>
                    </div>
                @else <span class="muted">—</span> @endif
            </td>
        </tr>
        @empty<tr><td colspan="5" class="empty">Nenhuma frota cadastrada.</td></tr>@endforelse
        </tbody>
    </table></div>
    {{ $frotas->links() }}
</div></main>
@endsection
