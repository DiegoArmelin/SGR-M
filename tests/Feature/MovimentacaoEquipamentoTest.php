<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\Motor;
use App\Models\MotivoRetirada;
use App\Models\PendenciaEquipamento;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\MotivosRetiradaSeeder;
use Tests\TestCase;

class MovimentacaoEquipamentoTest extends TestCase
{
    use RefreshDatabase;

    /** Carrega os motivos de ambas as classes em cada banco de teste isolado. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MotivosRetiradaSeeder::class);
    }

    /** Monta uma posição fictícia com um rodeiro e motor já instalados. */
    private function prepararEixo(): array
    {
        $frota = Frota::create(['codigo' => 'I', 'ativa' => true]);
        $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I01', 'ativo' => true]);
        $carro = Carro::create(['trem_id' => $trem->id, 'codigo' => 'I011', 'posicao' => 1]);
        $eixo = Eixo::create(['carro_id' => $carro->id, 'numero' => 1]);
        $rodeiro = Rodeiro::create(['numero_serie' => 'RD-ORIGINAL', 'status' => 'instalado']);
        $motor = Motor::create(['numero_serie' => 'MT-ORIGINAL', 'status' => 'instalado']);
        InstalacaoRodeiro::create([
            'eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id,
            'data_instalacao' => '2026-01-01',
        ]);
        InstalacaoMotor::create([
            'eixo_id' => $eixo->id, 'motor_id' => $motor->id,
            'data_instalacao' => '2026-01-01',
        ]);

        return compact('eixo', 'rodeiro', 'motor');
    }

    /** Uma troca deve atualizar status e guardar instalações ativa e histórica. */
    public function test_tecnico_substitui_rodeiro_preservando_historico(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $antigo] = $this->prepararEixo();
        $novo = Rodeiro::create(['numero_serie' => 'RD-ESTOQUE', 'status' => 'estoque']);
        $usuario = User::factory()->create(['perfil' => 'tecnico']);

        $this->actingAs($usuario)->post(route('equipamentos.movimentacao.store', [
            'eixo' => $eixo, 'tipo' => 'rodeiro',
        ]), [
            'numero_serie_saida' => $antigo->numero_serie,
            'numero_serie_entrada' => $novo->numero_serie,
            'data_movimentacao' => '2026-11-01',
            'motivo_retirada_id' => MotivoRetirada::where('codigo', 'ROD005')->value('id'),
        ])->assertRedirect(route('equipamentos.hierarquica', [
            'frota_id' => $eixo->carro->trem->frota_id,
            'trem_id' => $eixo->carro->trem_id,
            'carro_id' => $eixo->carro_id,
        ]));

        $this->assertDatabaseHas('rodeiros', ['id' => $antigo->id, 'status' => 'em_manutencao']);
        $this->assertDatabaseHas('rodeiros', ['id' => $novo->id, 'status' => 'instalado']);
        $this->assertSame(2, InstalacaoRodeiro::where('eixo_id', $eixo->id)->count());
        $this->assertSame(1, InstalacaoRodeiro::where('eixo_id', $eixo->id)->whereNull('data_retirada')->count());
        $this->assertDatabaseHas('instalacoes_rodeiros', [
            'rodeiro_id' => $antigo->id, 'motivo_retirada_id' => MotivoRetirada::where('codigo', 'ROD005')->value('id'),
        ]);
    }

    /** O fluxo de motor aplica a mesma regra transacional. */
    public function test_administrador_substitui_motor(): void
    {
        ['eixo' => $eixo, 'motor' => $antigo] = $this->prepararEixo();
        $novo = Motor::create(['numero_serie' => 'MT-ESTOQUE', 'status' => 'estoque']);
        $usuario = User::factory()->create(['perfil' => 'administrador']);

        $this->actingAs($usuario)->post(route('equipamentos.movimentacao.store', [
            'eixo' => $eixo, 'tipo' => 'motor',
        ]), [
            'numero_serie_saida' => $antigo->numero_serie,
            'numero_serie_entrada' => $novo->numero_serie,
            'data_movimentacao' => '2026-11-01',
            'motivo_retirada_id' => MotivoRetirada::where('codigo', 'MOT002')->value('id'),
        ])->assertRedirect();

        $this->assertDatabaseHas('motores', ['id' => $antigo->id, 'status' => 'em_manutencao']);
        $this->assertDatabaseHas('motores', ['id' => $novo->id, 'status' => 'instalado']);
        $this->assertSame(1, InstalacaoMotor::where('eixo_id', $eixo->id)->whereNull('data_retirada')->count());
    }

    /** O middleware impede que um gestor realize movimentos. */
    public function test_gestor_nao_pode_movimentar(): void
    {
        ['eixo' => $eixo] = $this->prepararEixo();
        $usuario = User::factory()->create(['perfil' => 'gestor']);

        $this->actingAs($usuario)
            ->get(route('equipamentos.movimentacao.create', ['eixo' => $eixo, 'tipo' => 'motor']))
            ->assertForbidden();
        $this->actingAs($usuario)
            ->post(route('equipamentos.movimentacao.store', ['eixo' => $eixo, 'tipo' => 'motor']))
            ->assertForbidden();

        $this->actingAs($usuario)->get(route('equipamentos.historico', $eixo))->assertOk();
    }

    /** Não deve instalar peça que já está em uso: não ocorre atualização parcial. */
    public function test_impede_equipamento_fora_do_estoque(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $antigo] = $this->prepararEixo();
        $outro = Rodeiro::create(['numero_serie' => 'RD-OCUPADO', 'status' => 'instalado']);
        $usuario = User::factory()->create(['perfil' => 'tecnico']);

        $this->actingAs($usuario)->post(route('equipamentos.movimentacao.store', [
            'eixo' => $eixo, 'tipo' => 'rodeiro',
        ]), [
            'numero_serie_saida' => $antigo->numero_serie,
            'numero_serie_entrada' => $outro->numero_serie,
            'data_movimentacao' => '2026-11-01',
            'motivo_retirada_id' => MotivoRetirada::where('codigo', 'ROD005')->value('id'),
        ])->assertSessionHasErrors('numero_serie_entrada');

        $this->assertDatabaseHas('rodeiros', ['id' => $antigo->id, 'status' => 'instalado']);
        $this->assertSame(1, InstalacaoRodeiro::where('eixo_id', $eixo->id)->whereNull('data_retirada')->count());
    }

    /** Confirmação de saída protege contra formulários desatualizados. */
    public function test_rejeita_serie_saida_diferente_da_instalada(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $antigo] = $this->prepararEixo();
        $novo = Rodeiro::create(['numero_serie' => 'RD-ESTOQUE', 'status' => 'estoque']);
        $usuario = User::factory()->create(['perfil' => 'tecnico']);

        $this->actingAs($usuario)->post(route('equipamentos.movimentacao.store', [
            'eixo' => $eixo, 'tipo' => 'rodeiro',
        ]), [
            'numero_serie_saida' => 'RD-INCORRETO',
            'numero_serie_entrada' => $novo->numero_serie,
            'data_movimentacao' => '2026-11-01',
            'motivo_retirada_id' => MotivoRetirada::where('codigo', 'ROD005')->value('id'),
        ])->assertSessionHasErrors('numero_serie_saida');

        $this->assertDatabaseHas('rodeiros', ['id' => $antigo->id, 'status' => 'instalado']);
        $this->assertDatabaseHas('rodeiros', ['id' => $novo->id, 'status' => 'estoque']);
    }

    /** Data futura é recusada com mensagem em português ("hoje", não "today"). */
    public function test_data_futura_recusada_com_mensagem_traduzida(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $antigo] = $this->prepararEixo();
        Rodeiro::create(['numero_serie' => 'RD-ESTOQUE', 'status' => 'estoque']);

        $this->actingAs(User::factory()->create(['perfil' => 'tecnico']))->post(route('equipamentos.movimentacao.store', [
            'eixo' => $eixo, 'tipo' => 'rodeiro',
        ]), [
            'numero_serie_saida' => $antigo->numero_serie,
            'numero_serie_entrada' => 'RD-ESTOQUE',
            'data_movimentacao' => now()->addDay()->format('Y-m-d'),
            'motivo_retirada_id' => MotivoRetirada::where('codigo', 'ROD005')->value('id'),
        ])->assertSessionHasErrors(['data_movimentacao' => 'O campo data da substituição deve ser uma data anterior ou igual a hoje.']);
    }

    /** Não aceita data anterior à instalação inicial. */
    public function test_impede_data_de_retirada_anterior_a_instalacao(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $antigo] = $this->prepararEixo();
        $novo = Rodeiro::create(['numero_serie' => 'RD-ESTOQUE', 'status' => 'estoque']);
        $usuario = User::factory()->create(['perfil' => 'tecnico']);

        $this->actingAs($usuario)->post(route('equipamentos.movimentacao.store', [
            'eixo' => $eixo, 'tipo' => 'rodeiro',
        ]), [
            'numero_serie_saida' => $antigo->numero_serie,
            'numero_serie_entrada' => $novo->numero_serie,
            'data_movimentacao' => '2025-12-31',
            'motivo_retirada_id' => MotivoRetirada::where('codigo', 'ROD005')->value('id'),
        ])->assertSessionHasErrors('data_movimentacao');

        $this->assertSame(1, InstalacaoRodeiro::where('eixo_id', $eixo->id)->whereNull('data_retirada')->count());
    }
    /** O motivo de uma pendência aberta da peça instalada aparece selecionado. */
    public function test_sugere_motivo_da_pendencia_aberta_do_rodeiro_instalado(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $rodeiro] = $this->prepararEixo();
        $usuario = User::factory()->create(['perfil' => 'tecnico']);
        $motivo = MotivoRetirada::where('codigo', 'ROD005')->firstOrFail();

        PendenciaEquipamento::create([
            'eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id,
            'motivo_retirada_id' => $motivo->id, 'descricao' => $motivo->descricao,
            'prioridade' => 'alta', 'situacao' => 'aberta', 'registrado_por' => $usuario->id,
        ]);

        $this->actingAs($usuario)
            ->get(route('equipamentos.movimentacao.create', ['eixo' => $eixo, 'tipo' => 'rodeiro']))
            ->assertOk()
            ->assertViewHas('motivoSugeridoId', $motivo->id)
            ->assertSee('value="' . $motivo->id . '" selected', false)
            ->assertSee('Motivo sugerido com base na pendência aberta');
    }

    /** Múltiplas pendências: usar a maior criticidade, não a mais recente. */
    public function test_prioriza_motivo_da_pendencia_mais_critica(): void
    {
        ['eixo' => $eixo, 'motor' => $motor] = $this->prepararEixo();
        $usuario = User::factory()->create(['perfil' => 'administrador']);
        $motivoCritico = MotivoRetirada::where('codigo', 'MOT002')->firstOrFail();
        $motivoBaixo = MotivoRetirada::where('codigo', 'MOT006')->firstOrFail();

        PendenciaEquipamento::create([
            'eixo_id' => $eixo->id, 'motor_id' => $motor->id,
            'motivo_retirada_id' => $motivoCritico->id,
            'descricao' => $motivoCritico->descricao, 'prioridade' => 'critica',
            'situacao' => 'aberta', 'registrado_por' => $usuario->id,
        ]);
        PendenciaEquipamento::create([
            'eixo_id' => $eixo->id, 'motor_id' => $motor->id,
            'motivo_retirada_id' => $motivoBaixo->id,
            'descricao' => $motivoBaixo->descricao, 'prioridade' => 'baixa',
            'situacao' => 'aberta', 'registrado_por' => $usuario->id,
        ]);

        $this->actingAs($usuario)->get(route('equipamentos.movimentacao.create', [
            'eixo' => $eixo, 'tipo' => 'motor',
        ]))->assertOk()
            ->assertViewHas('motivoSugeridoId', $motivoCritico->id);
    }

    /** Não reaproveitar motivo de pendência resolvida, outro equipamento ou outra peça. */
    public function test_nao_sugere_motivo_sem_pendencia_aberta_na_serie_e_posicao(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $rodeiro, 'motor' => $motor] = $this->prepararEixo();
        $usuario = User::factory()->create(['perfil' => 'tecnico']);
        $motivo = MotivoRetirada::where('codigo', 'ROD005')->firstOrFail();

        PendenciaEquipamento::create([
            'eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id,
            'motivo_retirada_id' => $motivo->id,
            'descricao' => $motivo->descricao, 'prioridade' => 'alta',
            'situacao' => 'resolvida', 'registrado_por' => $usuario->id,
        ]);

        $this->actingAs($usuario)->get(route('equipamentos.movimentacao.create', [
            'eixo' => $eixo, 'tipo' => 'rodeiro',
        ]))->assertOk()->assertViewHas('motivoSugeridoId', null);

        $this->actingAs($usuario)->get(route('equipamentos.movimentacao.create', [
            'eixo' => $eixo, 'tipo' => 'motor',
        ]))->assertOk()->assertViewHas('motivoSugeridoId', null);
    }

    /** A seleção preenchida pelo usuário após erro não é substituída pela sugestão. */
    public function test_valor_antigo_do_formulario_tem_precedencia_sobre_sugestao(): void
    {
        ['eixo' => $eixo, 'rodeiro' => $rodeiro] = $this->prepararEixo();
        $usuario = User::factory()->create(['perfil' => 'tecnico']);
        $motivoPendencia = MotivoRetirada::where('codigo', 'ROD005')->firstOrFail();
        $motivoManual = MotivoRetirada::where('codigo', 'ROD004')->firstOrFail();

        PendenciaEquipamento::create([
            'eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id,
            'motivo_retirada_id' => $motivoPendencia->id,
            'descricao' => $motivoPendencia->descricao, 'prioridade' => 'critica',
            'situacao' => 'aberta', 'registrado_por' => $usuario->id,
        ]);

        $this->actingAs($usuario)
            ->withSession(['_old_input' => ['motivo_retirada_id' => (string) $motivoManual->id]])
            ->get(route('equipamentos.movimentacao.create', ['eixo' => $eixo, 'tipo' => 'rodeiro']))
            ->assertOk()
            ->assertViewHas('motivoSugeridoId', $motivoPendencia->id)
            ->assertSee('value="' . $motivoManual->id . '" selected', false);
    }

}
