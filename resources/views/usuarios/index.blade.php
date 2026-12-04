@extends('layouts.app')
@section('title', 'Usuários — SGR-M')

@section('content')
<main class="container">
    <section class="card">
        <div class="page-header">
            <div>
                <h1 class="page-title">Usuários do sistema</h1>
                <p class="page-subtitle">Gerencie o acesso ao SGR-M por perfil. Esta área é exclusiva de administradores.</p>
            </div>
            <div class="page-actions">
                <a href="{{ route('usuarios.create') }}" class="btn btn-primary">+ Novo usuário</a>
            </div>
        </div>

        @if(session('success'))
            <div class="alert-success" role="status">{{ session('success') }}</div>
        @endif

        @php $perfis = ['administrador' => 'Administrador', 'gestor' => 'Gestor', 'tecnico' => 'Técnico']; @endphp

        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Cadastro</th></tr></thead>
                <tbody>
                    @forelse($usuarios as $usuario)
                        <tr>
                            <td><strong>{{ $usuario->name }}</strong></td>
                            <td>{{ $usuario->email }}</td>
                            <td><span class="badge badge-blue">{{ $perfis[$usuario->perfil] ?? ucfirst($usuario->perfil) }}</span></td>
                            <td>{{ $usuario->created_at?->format('d/m/Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty">Nenhum usuário cadastrado.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $usuarios->links() }}
    </section>
</main>
@endsection
