@extends('layouts.app')
@section('title', 'Novo usuário — SGR-M')

@section('content')
<main class="container">
    <section class="card">
        <div class="breadcrumb"><a href="{{ route('usuarios.index') }}">Usuários</a> / <strong>Novo usuário</strong></div>
        <h1 class="page-title">Cadastrar novo usuário</h1>
        <p class="page-subtitle">Informe os dados do novo acesso. Somente administradores podem realizar este cadastro.</p>

        @if($errors->any())
            <div class="alert-error" role="alert">
                <strong>Confira os campos informados.</strong>
                <ul>@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('usuarios.store') }}">
            @csrf

            <div class="form-group">
                <label class="form-label" for="name">Nome completo *</label>
                <input class="form-control" type="text" id="name" name="name"
                       value="{{ old('name') }}" maxlength="255" autocomplete="off" required>
                @error('name')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="email">E-mail *</label>
                <input class="form-control" type="email" id="email" name="email"
                       value="{{ old('email') }}" maxlength="255" autocomplete="off" required>
                @error('email')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="form-group">
                <label class="form-label" for="perfil">Perfil de acesso *</label>
                <select class="form-control" id="perfil" name="perfil" required>
                    <option value="">Selecione um perfil</option>
                    <option value="administrador" @selected(old('perfil') === 'administrador')>Administrador</option>
                    <option value="gestor" @selected(old('perfil') === 'gestor')>Gestor</option>
                    <option value="tecnico" @selected(old('perfil') === 'tecnico')>Técnico</option>
                </select>
                <small class="form-hint">Administrador: cadastros e importações; Gestor: consultas e gestão de pendências; Técnico: consultas, pendências e substituições.</small>
                @error('perfil')<small class="field-error">{{ $message }}</small>@enderror
            </div>

            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="password">Senha inicial *</label>
                    <input class="form-control" type="password" id="password" name="password"
                           minlength="8" autocomplete="new-password" required>
                    <small class="form-hint">Mínimo de 8 caracteres. Não compartilhe senhas de demonstração com usuários reais.</small>
                    @error('password')<small class="field-error">{{ $message }}</small>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label" for="password_confirmation">Confirmar senha *</label>
                    <input class="form-control" type="password" id="password_confirmation"
                           name="password_confirmation" minlength="8" autocomplete="new-password" required>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-primary">Cadastrar usuário</button>
                <a href="{{ route('usuarios.index') }}" class="btn btn-secondary">Cancelar</a>
            </div>
        </form>
    </section>
</main>
@endsection
