<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\Motor;
use App\Models\PendenciaEquipamento;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsultaHierarquicaTest extends TestCase
{
    use RefreshDatabase;

    /** Visitantes não podem acessar dados de equipamentos. */
    public function test_visitante_e_redirecionado_ao_login(): void
    {
        $this->get(route('equipamentos.hierarquica'))->assertRedirect(route('login'));
    }

    /** Os três perfis autenticados podem consultar a mesma página. */
    public function test_perfis_autenticados_podem_consultar_frotas(): void
    {
        Frota::create(['codigo' => 'I']);

        foreach (['administrador', 'gestor', 'tecnico'] as $perfil) {
            $usuario = User::factory()->create(['perfil' => $perfil]);

            $this->actingAs($usuario)
                ->get(route('equipamentos.hierarquica'))
                ->assertOk()
                ->assertSee('Frota I');
        }
    }

    /** Uma seleção legítima exibe os números de série e condições do rodeiro. */
    public function test_exibe_apenas_instalacoes_ativas_do_carro_selecionado(): void
    {
        $usuario = User::factory()->create(['perfil' => 'tecnico']);
        $frota = Frota::create(['codigo' => 'I']);
        $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I01']);
        $carro = Carro::create(['trem_id' => $trem->id, 'codigo' => 'I011', 'posicao' => 1]);
        $eixo = Eixo::create(['carro_id' => $carro->id, 'numero' => 1]);

        $rodeiro = Rodeiro::create([
            'numero_serie' => 'RD-ATIVO-001', 'status' => 'instalado',
            'diametro_lr' => 750.12, 'diametro_lo' => 749.80, 'periodicidade' => 87.5,
        ]);
        $motor = Motor::create(['numero_serie' => 'MT-ATIVO-001', 'status' => 'instalado']);
        $antigo = Rodeiro::create(['numero_serie' => 'RD-ANTIGO-002', 'status' => 'em_manutencao']);

        InstalacaoRodeiro::create([
            'eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id, 'data_instalacao' => '2026-01-01',
        ]);
        InstalacaoMotor::create([
            'eixo_id' => $eixo->id, 'motor_id' => $motor->id, 'data_instalacao' => '2026-01-01',
        ]);
        InstalacaoRodeiro::create([
            'eixo_id' => $eixo->id, 'rodeiro_id' => $antigo->id,
            'data_instalacao' => '2025-01-01', 'data_retirada' => '2025-12-31',
        ]);

        $this->actingAs($usuario)
            ->get(route('equipamentos.hierarquica', [
                'frota_id' => $frota->id, 'trem_id' => $trem->id, 'carro_id' => $carro->id,
            ]))
            ->assertOk()
            ->assertSee('RD-ATIVO-001')
            ->assertSee('MT-ATIVO-001')
            ->assertSee('750,12')
            ->assertSee('87,50')
            ->assertDontSee('RD-ANTIGO-002');
    }

    /** Não permite combinar carro e trem de composições diferentes. */
    public function test_rejeita_carro_que_nao_pertence_ao_trem(): void
    {
        $usuario = User::factory()->create(['perfil' => 'gestor']);
        $frota = Frota::create(['codigo' => 'I']);
        $tremA = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I01']);
        $tremB = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I02']);
        $carroB = Carro::create(['trem_id' => $tremB->id, 'codigo' => 'I021', 'posicao' => 1]);

        $this->actingAs($usuario)->get(route('equipamentos.hierarquica', [
            'frota_id' => $frota->id, 'trem_id' => $tremA->id, 'carro_id' => $carroB->id,
        ]))->assertNotFound();
    }

    /** Um trem de outra frota não pode ser consultado como se pertencesse à primeira. */
    public function test_rejeita_trem_de_outra_frota(): void
    {
        $usuario = User::factory()->create(['perfil' => 'tecnico']);
        $frotaI = Frota::create(['codigo' => 'I']);
        $frotaJ = Frota::create(['codigo' => 'J']);
        $tremJ = Trem::create(['frota_id' => $frotaJ->id, 'codigo' => 'J26']);

        $this->actingAs($usuario)->get(route('equipamentos.hierarquica', [
            'frota_id' => $frotaI->id, 'trem_id' => $tremJ->id,
        ]))->assertNotFound();
    }

    /** IDs inválidos são rejeitados pelo validador HTTP com redirecionamento. */
    public function test_rejeita_filtros_invalidos(): void
    {
        $usuario = User::factory()->create(['perfil' => 'tecnico']);

        // A frota precisa ser um identificador inteiro e existente.
        $this->actingAs($usuario)
            ->get(route('equipamentos.hierarquica', ['frota_id' => 'abc']))
            ->assertSessionHasErrors('frota_id');

        // O ID 99999 não existe no banco temporário de testes.
        // Por isso, a validação de entrada é executada antes da hierarquia.
        $this->actingAs($usuario)
            ->get(route('equipamentos.hierarquica', ['trem_id' => 99999]))
            ->assertSessionHasErrors('trem_id');
    }

    /** Um trem válido não pode ser selecionado sem indicar sua frota. */
    public function test_rejeita_trem_existente_sem_frota(): void
    {
        $usuario = User::factory()->create(['perfil' => 'tecnico']);
        $frota = Frota::create(['codigo' => 'I']);
        $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I01']);

        // Os IDs são válidos, mas a seleção é hierarquicamente incompleta.
        // O controller deve retornar 404 e não exibir dados inconsistentes.
        $this->actingAs($usuario)
            ->get(route('equipamentos.hierarquica', ['trem_id' => $trem->id]))
            ->assertNotFound();
    }
    /** Somente o trem selecionado já deve exibir carros, equipamentos e condições. */
    public function test_selecionar_trem_exibe_todos_os_carros_com_periodicidades_e_pendencias_ativas(): void
    {
        $usuario = User::factory()->create(['perfil' => 'gestor']);
        $frota = Frota::create(['codigo' => 'I']);
        $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I01']);
        $outroTrem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I02']);
        $carro1 = Carro::create(['trem_id' => $trem->id, 'codigo' => 'I011', 'posicao' => 1]);
        $carro2 = Carro::create(['trem_id' => $trem->id, 'codigo' => 'I012', 'posicao' => 2]);
        $carroExterno = Carro::create(['trem_id' => $outroTrem->id, 'codigo' => 'I021', 'posicao' => 1]);
        $eixo1 = Eixo::create(['carro_id' => $carro1->id, 'numero' => 1]);
        $eixo2 = Eixo::create(['carro_id' => $carro2->id, 'numero' => 2]);
        $eixoExterno = Eixo::create(['carro_id' => $carroExterno->id, 'numero' => 1]);

        $rodeiro = Rodeiro::create([
            'numero_serie' => 'RD-CARRO1', 'status' => 'instalado',
            'diametro_lr' => 744.35, 'diametro_lo' => 748.90, 'periodicidade' => 103.50,
        ]);
        $motor = Motor::create(['numero_serie' => 'MT-CARRO1', 'status' => 'instalado', 'periodicidade' => 112.25]);
        $rodeiro2 = Rodeiro::create([
            'numero_serie' => 'RD-CARRO2', 'status' => 'instalado',
            'diametro_lr' => 770.00, 'diametro_lo' => 771.00, 'periodicidade' => 81.00,
        ]);
        $motor2 = Motor::create(['numero_serie' => 'MT-CARRO2', 'status' => 'instalado', 'periodicidade' => 84.00]);
        $fora = Rodeiro::create(['numero_serie' => 'RD-OUTRO-TREM', 'status' => 'instalado']);
        $antigo = Rodeiro::create(['numero_serie' => 'RD-RETIRADO', 'status' => 'em_manutencao']);

        foreach ([[$eixo1, $rodeiro], [$eixo2, $rodeiro2], [$eixoExterno, $fora]] as [$eixo, $r]) {
            InstalacaoRodeiro::create([
                'eixo_id' => $eixo->id, 'rodeiro_id' => $r->id, 'data_instalacao' => '2026-01-01',
            ]);
        }
        foreach ([[$eixo1, $motor], [$eixo2, $motor2]] as [$eixo, $m]) {
            InstalacaoMotor::create([
                'eixo_id' => $eixo->id, 'motor_id' => $m->id, 'data_instalacao' => '2026-01-01',
            ]);
        }
        InstalacaoRodeiro::create([
            'eixo_id' => $eixo1->id, 'rodeiro_id' => $antigo->id,
            'data_instalacao' => '2025-01-01', 'data_retirada' => '2025-12-31',
        ]);

        PendenciaEquipamento::create([
            'eixo_id' => $eixo1->id, 'rodeiro_id' => $rodeiro->id,
            'descricao' => 'Desgaste no rodeiro instalado',
            'prioridade' => 'critica', 'situacao' => 'aberta', 'registrado_por' => $usuario->id,
        ]);
        PendenciaEquipamento::create([
            'eixo_id' => $eixo1->id, 'motor_id' => $motor->id,
            'descricao' => 'Falha no motor instalado',
            'prioridade' => 'alta', 'situacao' => 'aberta', 'registrado_por' => $usuario->id,
        ]);
        PendenciaEquipamento::create([
            'eixo_id' => $eixo1->id, 'rodeiro_id' => $antigo->id,
            'descricao' => 'Problema na peça retirada',
            'prioridade' => 'critica', 'situacao' => 'aberta', 'registrado_por' => $usuario->id,
        ]);
        PendenciaEquipamento::create([
            'eixo_id' => $eixo2->id, 'rodeiro_id' => $rodeiro2->id,
            'descricao' => 'Pendência já resolvida',
            'prioridade' => 'baixa', 'situacao' => 'resolvida', 'registrado_por' => $usuario->id,
        ]);

        $this->actingAs($usuario)
            ->get(route('equipamentos.hierarquica', [
                'frota_id' => $frota->id, 'trem_id' => $trem->id,
            ]))
            ->assertOk()
            ->assertSee('Carro I011')
            ->assertSee('Carro I012')
            ->assertSee('RD-CARRO1')
            ->assertSee('MT-CARRO1')
            ->assertSee('RD-CARRO2')
            ->assertSee('MT-CARRO2')
            ->assertSee('744,35')
            ->assertSee('103,50%')
            ->assertSee('112,25%')
            ->assertSee('Desgaste no rodeiro instalado')
            ->assertSee('Falha no motor instalado')
            ->assertDontSee('Problema na peça retirada')
            ->assertDontSee('Pendência já resolvida')
            ->assertDontSee('RD-RETIRADO')
            ->assertDontSee('RD-OUTRO-TREM')
            ->assertDontSee('I021');
    }

    /** O filtro por carro continua disponível depois da visão completa do trem. */
    public function test_filtro_opcional_de_carro_restringe_eixos_e_pendencias(): void
    {
        $usuario = User::factory()->create(['perfil' => 'tecnico']);
        $frota = Frota::create(['codigo' => 'J']);
        $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'J26']);
        $carro1 = Carro::create(['trem_id' => $trem->id, 'codigo' => 'J261', 'posicao' => 1]);
        $carro2 = Carro::create(['trem_id' => $trem->id, 'codigo' => 'J262', 'posicao' => 2]);
        $eixo1 = Eixo::create(['carro_id' => $carro1->id, 'numero' => 1]);
        $eixo2 = Eixo::create(['carro_id' => $carro2->id, 'numero' => 1]);
        $rod1 = Rodeiro::create(['numero_serie' => 'RD-J261', 'status' => 'instalado']);
        $rod2 = Rodeiro::create(['numero_serie' => 'RD-J262', 'status' => 'instalado']);
        foreach ([[$eixo1, $rod1], [$eixo2, $rod2]] as [$eixo, $rod]) {
            InstalacaoRodeiro::create([
                'eixo_id' => $eixo->id, 'rodeiro_id' => $rod->id, 'data_instalacao' => '2026-01-01',
            ]);
        }

        $this->actingAs($usuario)
            ->get(route('equipamentos.hierarquica', [
                'frota_id' => $frota->id, 'trem_id' => $trem->id, 'carro_id' => $carro1->id,
            ]))
            ->assertOk()
            ->assertSee('RD-J261')
            ->assertDontSee('RD-J262')
            ->assertSee('Todos os carros');
    }

}
