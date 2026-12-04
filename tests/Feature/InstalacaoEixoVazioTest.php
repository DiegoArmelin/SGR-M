<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\Motor;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Primeira instalação de rodeiro/motor em eixo sem equipamento. */
class InstalacaoEixoVazioTest extends TestCase
{
    use RefreshDatabase;

    private Eixo $eixo;

    protected function setUp(): void
    {
        parent::setUp();
        $frota = Frota::create(['codigo' => 'T', 'ativa' => true]);
        $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'T01', 'ativo' => true]);
        $carro = Carro::create(['trem_id' => $trem->id, 'codigo' => 'T011', 'posicao' => 1, 'ativo' => true]);
        $this->eixo = Eixo::create(['carro_id' => $carro->id, 'numero' => 1, 'ativo' => true]);
    }

    private function usuario(string $perfil = 'tecnico'): User
    {
        return User::factory()->create(['perfil' => $perfil]);
    }

    private function instalar(string $tipo, array $dados, string $perfil = 'tecnico')
    {
        return $this->actingAs($this->usuario($perfil))->post(
            route('equipamentos.instalacao.store', ['eixo' => $this->eixo, 'tipo' => $tipo]),
            $dados + ['data_instalacao' => '2026-12-01']
        );
    }

    public function test_instala_rodeiro_e_motor_em_eixo_vazio(): void
    {
        $rodeiro = Rodeiro::create(['numero_serie' => 'RD-NOVO', 'status' => 'estoque']);
        $motor = Motor::create(['numero_serie' => 'MT-NOVO', 'status' => 'estoque']);

        $this->instalar('rodeiro', ['numero_serie_estoque' => 'RD-NOVO'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('equipamentos.hierarquica', [
                'frota_id' => $this->eixo->carro->trem->frota_id,
                'trem_id' => $this->eixo->carro->trem_id,
                'carro_id' => $this->eixo->carro_id,
            ]));
        // Série digitada prevalece sobre a lista, como na substituição.
        $this->instalar('motor', ['numero_serie_estoque' => 'OUTRO', 'numero_serie_entrada' => ' MT-NOVO ', 'observacoes' => 'Montagem inicial'], 'administrador')
            ->assertSessionHasNoErrors();

        $this->assertSame('instalado', $rodeiro->fresh()->status);
        $this->assertSame('instalado', $motor->fresh()->status);
        $this->assertDatabaseHas('instalacoes_rodeiros', [
            'eixo_id' => $this->eixo->id, 'rodeiro_id' => $rodeiro->id, 'data_retirada' => null,
        ]);
        $this->assertDatabaseHas('instalacoes_motores', [
            'eixo_id' => $this->eixo->id, 'motor_id' => $motor->id, 'observacoes' => 'Montagem inicial',
        ]);

        // A consulta hierárquica passa a mostrar os equipamentos e a opção de troca.
        $this->get(route('equipamentos.hierarquica', [
            'frota_id' => $this->eixo->carro->trem->frota_id,
            'trem_id' => $this->eixo->carro->trem_id,
            'carro_id' => $this->eixo->carro_id,
        ]))->assertOk()->assertSee('RD-NOVO')->assertSee('MT-NOVO')
            ->assertSee('Trocar rodeiro')->assertDontSee('Instalar rodeiro');
    }

    public function test_hierarquica_oferece_instalar_em_eixo_vazio(): void
    {
        $this->actingAs($this->usuario())->get(route('equipamentos.hierarquica', [
            'frota_id' => $this->eixo->carro->trem->frota_id,
            'trem_id' => $this->eixo->carro->trem_id,
            'carro_id' => $this->eixo->carro_id,
        ]))->assertOk()
            ->assertSee(route('equipamentos.instalacao.create', ['eixo' => $this->eixo, 'tipo' => 'rodeiro']), false)
            ->assertSee(route('equipamentos.instalacao.create', ['eixo' => $this->eixo, 'tipo' => 'motor']), false)
            ->assertDontSee('Trocar rodeiro');

        Rodeiro::create(['numero_serie' => 'RD-LISTA', 'status' => 'estoque']);
        Rodeiro::create(['numero_serie' => 'RD-MANUT', 'status' => 'em_manutencao']);
        $this->get(route('equipamentos.instalacao.create', ['eixo' => $this->eixo, 'tipo' => 'rodeiro']))
            ->assertOk()->assertSee('Instalação de rodeiro')->assertSee('RD-LISTA')->assertDontSee('RD-MANUT');
    }

    public function test_gestor_nao_instala(): void
    {
        Rodeiro::create(['numero_serie' => 'RD-NOVO', 'status' => 'estoque']);
        $this->instalar('rodeiro', ['numero_serie_estoque' => 'RD-NOVO'], 'gestor')->assertForbidden();
        $this->assertSame(0, InstalacaoRodeiro::count());
    }

    public function test_rejeita_equipamento_fora_de_estoque_ou_inexistente(): void
    {
        Rodeiro::create(['numero_serie' => 'RD-MANUT', 'status' => 'em_manutencao']);

        $this->instalar('rodeiro', ['numero_serie_entrada' => 'RD-MANUT'])->assertSessionHasErrors('numero_serie_entrada');
        $this->instalar('rodeiro', ['numero_serie_entrada' => 'RD-NAO-EXISTE'])->assertSessionHasErrors('numero_serie_entrada');
        $this->instalar('rodeiro', [])->assertSessionHasErrors('numero_serie_entrada');
        $this->instalar('rodeiro', ['numero_serie_entrada' => 'RD-MANUT', 'data_instalacao' => now()->addDay()->format('Y-m-d')])
            ->assertSessionHasErrors(['data_instalacao' => 'O campo data da instalação deve ser uma data anterior ou igual a hoje.']);

        $this->assertSame(0, InstalacaoRodeiro::count());
    }

    public function test_rejeita_eixo_ocupado_e_equipamento_ja_instalado(): void
    {
        $instalado = Motor::create(['numero_serie' => 'MT-ATUAL', 'status' => 'instalado']);
        InstalacaoMotor::create(['eixo_id' => $this->eixo->id, 'motor_id' => $instalado->id, 'data_instalacao' => '2026-01-01']);
        Motor::create(['numero_serie' => 'MT-NOVO', 'status' => 'estoque']);

        $this->instalar('motor', ['numero_serie_entrada' => 'MT-NOVO'])->assertSessionHasErrors('eixo');

        // Status incorreto no cadastro: "estoque", mas com instalação ativa em outro eixo.
        $outroEixo = Eixo::create(['carro_id' => $this->eixo->carro_id, 'numero' => 2, 'ativo' => true]);
        $inconsistente = Rodeiro::create(['numero_serie' => 'RD-INCONSISTENTE', 'status' => 'estoque']);
        InstalacaoRodeiro::create(['eixo_id' => $outroEixo->id, 'rodeiro_id' => $inconsistente->id, 'data_instalacao' => '2026-01-01']);
        $this->instalar('rodeiro', ['numero_serie_entrada' => 'RD-INCONSISTENTE'])->assertSessionHasErrors('numero_serie_entrada');

        $this->assertSame(1, InstalacaoMotor::count());
        $this->assertSame('estoque', Motor::where('numero_serie', 'MT-NOVO')->value('status'));
    }

    public function test_rejeita_carro_inativo_e_data_anterior_a_ultima_retirada(): void
    {
        Rodeiro::create(['numero_serie' => 'RD-NOVO', 'status' => 'estoque']);
        $antigo = Rodeiro::create(['numero_serie' => 'RD-ANTIGO', 'status' => 'em_manutencao']);
        InstalacaoRodeiro::create([
            'eixo_id' => $this->eixo->id, 'rodeiro_id' => $antigo->id,
            'data_instalacao' => '2026-01-01', 'data_retirada' => '2026-11-15',
        ]);

        $this->instalar('rodeiro', ['numero_serie_entrada' => 'RD-NOVO', 'data_instalacao' => '2026-11-10'])
            ->assertSessionHasErrors('data_instalacao');

        $this->eixo->carro->update(['ativo' => false]);
        $this->instalar('rodeiro', ['numero_serie_entrada' => 'RD-NOVO', 'data_instalacao' => '2026-11-20'])
            ->assertSessionHasErrors('eixo');

        $this->assertSame(1, InstalacaoRodeiro::count());
    }
}
