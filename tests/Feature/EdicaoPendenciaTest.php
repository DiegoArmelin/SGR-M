<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoRodeiro;
use App\Models\MotivoRetirada;
use App\Models\PendenciaEquipamento;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Database\Seeders\MotivosRetiradaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Edição de motivo, prioridade e observações de pendências abertas. */
class EdicaoPendenciaTest extends TestCase
{
    use RefreshDatabase;

    private PendenciaEquipamento $pendencia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MotivosRetiradaSeeder::class);

        $frota = Frota::create(['codigo' => 'I']);
        $trem = Trem::create(['codigo' => 'I01', 'frota_id' => $frota->id]);
        $carro = Carro::create(['codigo' => 'I011', 'trem_id' => $trem->id, 'posicao' => 1]);
        $eixo = Eixo::create(['carro_id' => $carro->id, 'numero' => 1]);
        $rodeiro = Rodeiro::create(['numero_serie' => 'RD-EDIT', 'status' => 'instalado']);
        InstalacaoRodeiro::create(['eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id, 'data_instalacao' => '2026-01-01']);

        $motivo = MotivoRetirada::where('tipo_equipamento', 'rodeiro')->where('ativo', true)->firstOrFail();
        $this->pendencia = PendenciaEquipamento::create([
            'eixo_id' => $eixo->id,
            'rodeiro_id' => $rodeiro->id,
            'motivo_retirada_id' => $motivo->id,
            'descricao' => $motivo->descricao,
            'prioridade' => 'baixa',
            'situacao' => 'aberta',
            'registrado_por' => User::factory()->create(['perfil' => 'tecnico'])->id,
        ]);
    }

    public function test_tres_perfis_editam_motivo_prioridade_e_observacoes(): void
    {
        $this->get(route('pendencias.edit', $this->pendencia))->assertRedirect(route('login'));

        $novoMotivo = MotivoRetirada::where('tipo_equipamento', 'rodeiro')->where('ativo', true)
            ->where('id', '!=', $this->pendencia->motivo_retirada_id)->firstOrFail();

        foreach (['administrador', 'gestor', 'tecnico'] as $perfil) {
            $this->actingAs(User::factory()->create(['perfil' => $perfil]))
                ->get(route('pendencias.edit', $this->pendencia))
                ->assertOk()->assertSee('Editar pendência técnica')->assertSee('RD-EDIT');

            $this->put(route('pendencias.update', $this->pendencia), [
                'motivo_retirada_id' => $novoMotivo->id,
                'prioridade' => 'critica',
                'observacoes' => 'Revisado por ' . $perfil,
            ])->assertRedirect(route('pendencias.index'))->assertSessionHas('success');
        }

        $this->pendencia->refresh();
        $this->assertSame($novoMotivo->id, $this->pendencia->motivo_retirada_id);
        $this->assertSame($novoMotivo->descricao, $this->pendencia->descricao);
        $this->assertSame('critica', $this->pendencia->prioridade);
        $this->assertSame('Revisado por tecnico', $this->pendencia->observacoes);
        $this->assertSame('aberta', $this->pendencia->situacao);
    }

    public function test_rejeita_motivo_de_outro_tipo_e_prioridade_invalida(): void
    {
        $this->actingAs(User::factory()->create(['perfil' => 'gestor']));
        $motivoMotor = MotivoRetirada::where('tipo_equipamento', 'motor')->firstOrFail();

        $this->put(route('pendencias.update', $this->pendencia), [
            'motivo_retirada_id' => $motivoMotor->id, 'prioridade' => 'alta',
        ])->assertSessionHasErrors('motivo_retirada_id');

        $this->put(route('pendencias.update', $this->pendencia), [
            'motivo_retirada_id' => $this->pendencia->motivo_retirada_id, 'prioridade' => 'urgente',
        ])->assertSessionHasErrors('prioridade');

        $this->assertSame('baixa', $this->pendencia->fresh()->prioridade);
    }

    public function test_pendencia_resolvida_nao_pode_ser_editada(): void
    {
        $this->pendencia->update(['situacao' => 'resolvida', 'resolvida_em' => now()]);
        $this->actingAs(User::factory()->create(['perfil' => 'administrador']));

        $this->get(route('pendencias.edit', $this->pendencia))
            ->assertRedirect(route('pendencias.index'))->assertSessionHasErrors('pendencia');

        $this->put(route('pendencias.update', $this->pendencia), [
            'motivo_retirada_id' => $this->pendencia->motivo_retirada_id, 'prioridade' => 'critica',
        ])->assertSessionHasErrors('pendencia');

        $this->assertSame('baixa', $this->pendencia->fresh()->prioridade);
    }

    public function test_listagem_exibe_editar_apenas_para_abertas_e_volta_com_filtros(): void
    {
        $this->actingAs(User::factory()->create(['perfil' => 'gestor']))
            ->get(route('pendencias.index'))
            ->assertSee(route('pendencias.edit', $this->pendencia));

        $retorno = route('pendencias.index', ['prioridade' => 'baixa']);
        $this->put(route('pendencias.update', $this->pendencia), [
            'motivo_retirada_id' => $this->pendencia->motivo_retirada_id,
            'prioridade' => 'media',
            'retorno' => $retorno,
        ])->assertRedirect($retorno);

        // URL externa no retorno é ignorada.
        $this->put(route('pendencias.update', $this->pendencia), [
            'motivo_retirada_id' => $this->pendencia->motivo_retirada_id,
            'prioridade' => 'media',
            'retorno' => 'https://exemplo.com/pendencias',
        ])->assertRedirect(route('pendencias.index'));

        $this->pendencia->update(['situacao' => 'resolvida']);
        $this->get(route('pendencias.index'))
            ->assertDontSee(route('pendencias.edit', $this->pendencia));
    }
}
