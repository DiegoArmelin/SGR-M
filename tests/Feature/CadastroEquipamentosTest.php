<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoRodeiro;
use App\Models\Motor;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cadastro e atualização de rodeiros e motores pelo administrador. */
class CadastroEquipamentosTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['perfil' => 'administrador']);
    }

    public function test_somente_administrador_acessa_cadastro(): void
    {
        $this->get(route('equipamentos.create'))->assertRedirect(route('login'));

        foreach (['gestor', 'tecnico'] as $perfil) {
            $this->actingAs(User::factory()->create(['perfil' => $perfil]))
                ->get(route('equipamentos.create'))->assertForbidden();
            $this->post(route('equipamentos.store'), [
                'tipo' => 'motor', 'numero_serie' => 'MT-X', 'status' => 'estoque',
            ])->assertForbidden();
        }

        $this->actingAs($this->admin())->get(route('equipamentos.create'))
            ->assertOk()->assertSee('Cadastrar equipamento');
    }

    public function test_cadastra_rodeiro_e_motor_com_serie_em_maiusculas(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('equipamentos.store'), [
            'tipo' => 'rodeiro', 'numero_serie' => ' rd-novo-01 ', 'status' => 'estoque',
            'diametro_lr' => '760.5', 'diametro_lo' => '761', 'periodicidade' => '45.2',
        ])->assertRedirect()->assertSessionHas('success');

        $rodeiro = Rodeiro::where('numero_serie', 'RD-NOVO-01')->firstOrFail();
        $this->assertSame('estoque', $rodeiro->status);
        $this->assertSame('760.50', $rodeiro->diametro_lr);
        $this->assertNotNull($rodeiro->data_atualizacao_condicao);

        $this->post(route('equipamentos.store'), [
            'tipo' => 'motor', 'numero_serie' => 'MT-NOVO-01', 'status' => 'em_manutencao',
            'periodicidade' => '101',
        ])->assertRedirect();

        $this->assertDatabaseHas('motores', ['numero_serie' => 'MT-NOVO-01', 'status' => 'em_manutencao']);
    }

    public function test_rejeita_serie_duplicada_e_status_instalado_manual(): void
    {
        Rodeiro::create(['numero_serie' => 'RD-DUP', 'status' => 'estoque']);
        $this->actingAs($this->admin());

        $this->post(route('equipamentos.store'), [
            'tipo' => 'rodeiro', 'numero_serie' => 'rd-dup', 'status' => 'estoque',
        ])->assertSessionHasErrors('numero_serie');

        $this->post(route('equipamentos.store'), [
            'tipo' => 'rodeiro', 'numero_serie' => 'RD-OUTRO', 'status' => 'instalado',
        ])->assertSessionHasErrors('status');

        // A mesma série pode existir como motor: a unicidade é por tipo.
        $this->post(route('equipamentos.store'), [
            'tipo' => 'motor', 'numero_serie' => 'RD-DUP', 'status' => 'estoque',
        ])->assertSessionHasNoErrors();
    }

    public function test_atualiza_condicoes_e_preserva_status_de_equipamento_instalado(): void
    {
        $frota = Frota::create(['codigo' => 'I']);
        $trem = Trem::create(['codigo' => 'I01', 'frota_id' => $frota->id]);
        $carro = Carro::create(['codigo' => 'I011', 'trem_id' => $trem->id, 'posicao' => 1]);
        $eixo = Eixo::create(['carro_id' => $carro->id, 'numero' => 1]);
        $rodeiro = Rodeiro::create(['numero_serie' => 'RD-INST', 'status' => 'instalado', 'diametro_lr' => 760]);
        InstalacaoRodeiro::create(['eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id, 'data_instalacao' => '2026-01-01']);

        $this->actingAs($this->admin())
            ->get(route('equipamentos.edit', ['tipo' => 'rodeiro', 'id' => $rodeiro->id]))
            ->assertOk()->assertSee('Atualizar rodeiro')->assertSee('a situação só muda pela substituição');

        $this->put(route('equipamentos.update', ['tipo' => 'rodeiro', 'id' => $rodeiro->id]), [
            'numero_serie' => 'RD-INST', 'status' => 'inativo',
            'diametro_lr' => '744.10', 'diametro_lo' => '745.00', 'periodicidade' => '99',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $rodeiro->refresh();
        $this->assertSame('instalado', $rodeiro->status);
        $this->assertSame('744.10', $rodeiro->diametro_lr);
        $this->assertNotNull($rodeiro->data_atualizacao_condicao);

        $motor = Motor::create(['numero_serie' => 'MT-EST', 'status' => 'estoque']);
        $this->put(route('equipamentos.update', ['tipo' => 'motor', 'id' => $motor->id]), [
            'numero_serie' => 'MT-EST-2', 'status' => 'inativo',
        ])->assertRedirect();
        $this->assertDatabaseHas('motores', ['id' => $motor->id, 'numero_serie' => 'MT-EST-2', 'status' => 'inativo']);
    }

    public function test_listagem_mostra_acoes_somente_ao_administrador_e_filtra_condicao(): void
    {
        Rodeiro::create(['numero_serie' => 'RD-VENCIDO', 'status' => 'estoque', 'periodicidade' => 120]);
        Rodeiro::create(['numero_serie' => 'RD-OK', 'status' => 'estoque', 'periodicidade' => 50]);

        $this->actingAs($this->admin())->get(route('equipamentos.index'))
            ->assertOk()->assertSee('+ Novo equipamento')->assertSee('Editar');

        $this->actingAs(User::factory()->create(['perfil' => 'gestor']))
            ->get(route('equipamentos.index', ['condicao' => 'periodicidade_vencida']))
            ->assertOk()->assertDontSee('+ Novo equipamento')
            ->assertSee('RD-VENCIDO')->assertDontSee('RD-OK');
    }
}
