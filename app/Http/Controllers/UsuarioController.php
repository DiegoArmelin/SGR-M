<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Cadastro de novos usuários, exclusivo do perfil administrador.
 * A autorização é aplicada no middleware das rotas.
 */
class UsuarioController extends Controller
{
    /** Lista de usuários sem expor senhas nem tokens. */
    public function index(): View
    {
        return view('usuarios.index', [
            'usuarios' => User::query()
                ->select(['id', 'name', 'email', 'perfil', 'created_at'])
                ->orderBy('name')
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('usuarios.create');
    }

    /** Valida identidade, perfil, confirmação da senha e e-mail único. */
    public function store(Request $request): RedirectResponse
    {
        // Uniformiza o e-mail antes de verificar unicidade, evitando cadastros
        // diferenciados somente por letras maiúsculas/minúsculas.
        if (is_string($request->input('email'))) {
            $request->merge([
                'email' => mb_strtolower(trim($request->input('email'))),
            ]);
        }

        $dados = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'perfil' => ['required', Rule::in([
                User::PERFIL_ADMINISTRADOR,
                User::PERFIL_GESTOR,
                User::PERFIL_TECNICO,
            ])],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], [
            'name' => 'nome',
            'email' => 'e-mail',
            'perfil' => 'perfil',
            'password' => 'senha',
        ]);

        $dados['email'] = mb_strtolower(trim($dados['email']));
        $dados['name'] = trim($dados['name']);

        // User define cast "password => hashed": o Laravel armazena apenas
        // o hash da senha, nunca sua versão em texto.
        User::create($dados);

        return redirect()->route('usuarios.index')
            ->with('success', 'Usuário cadastrado com sucesso.');
    }
}
