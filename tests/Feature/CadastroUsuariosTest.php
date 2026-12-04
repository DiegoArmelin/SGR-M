<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CadastroUsuariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_nao_pode_acessar_cadastro(): void
    {
        $this->get(route('usuarios.index'))->assertRedirect(route('login'));
        $this->get(route('usuarios.create'))->assertRedirect(route('login'));
        $this->post(route('usuarios.store'), [])->assertRedirect(route('login'));
    }

    public function test_gestor_e_tecnico_nao_podem_consultar_ou_cadastrar(): void
    {
        foreach (['gestor', 'tecnico'] as $perfil) {
            $this->actingAs(User::factory()->create(['perfil' => $perfil]))
                ->get(route('usuarios.index'))->assertForbidden();
            $this->get(route('usuarios.create'))->assertForbidden();
            $this->post(route('usuarios.store'), $this->dados())->assertForbidden();
        }
        $this->assertDatabaseMissing('users', ['email' => 'novo@example.com']);
    }

    public function test_administrador_cadastra_usuario_com_senha_hash_e_perfil(): void
    {
        $this->actingAs(User::factory()->create(['perfil' => 'administrador']))
            ->post(route('usuarios.store'), $this->dados())
            ->assertRedirect(route('usuarios.index'));

        $novo = User::where('email', 'novo@example.com')->firstOrFail();
        $this->assertSame('gestor', $novo->perfil);
        $this->assertSame('Usuário de Teste', $novo->name);
        $this->assertTrue(Hash::check('SenhaSegura123!', $novo->password));
        $this->assertNotSame('SenhaSegura123!', $novo->password);
    }

    public function test_administrador_pode_listar_usuarios_sem_expor_senhas(): void
    {
        $this->actingAs(User::factory()->create(['perfil' => 'administrador']))
            ->get(route('usuarios.index'))
            ->assertOk()
            ->assertSee('Usuários do sistema')
            ->assertSee('Novo usuário')
            ->assertDontSee('SenhaSegura123!');
    }

    public function test_email_duplicado_e_perfil_invalido_sao_rejeitados(): void
    {
        User::factory()->create(['email' => 'novo@example.com']);
        $this->actingAs(User::factory()->create(['perfil' => 'administrador']));

        $this->post(route('usuarios.store'), $this->dados())
            ->assertSessionHasErrors('email');

        $this->post(route('usuarios.store'), array_merge($this->dados(), [
            'email' => 'outro@example.com',
            'perfil' => 'superusuario',
        ]))->assertSessionHasErrors('perfil');
    }

    public function test_senha_exige_confirmacao_e_tamanho_minimo(): void
    {
        $this->actingAs(User::factory()->create(['perfil' => 'administrador']));

        $this->post(route('usuarios.store'), array_merge($this->dados(), [
            'password' => '123',
            'password_confirmation' => 'diferente',
        ]))->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'novo@example.com']);
    }

    private function dados(): array
    {
        return [
            'name' => 'Usuário de Teste',
            'email' => 'novo@example.com',
            'perfil' => 'gestor',
            'password' => 'SenhaSegura123!',
            'password_confirmation' => 'SenhaSegura123!',
        ];
    }
}
