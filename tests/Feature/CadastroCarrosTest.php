<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoRodeiro;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cadastro de carros (e seus eixos) na tela de edição do trem. */
class CadastroCarrosTest extends TestCase
{
    use RefreshDatabase;

    private Trem $trem;

    protected function setUp(): void
    {
        parent::setUp();
        $frota = Frota::create(['codigo' => 'T', 'ativa' => true]);
        $this->trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'T01', 'ativo' => true]);
    }

    private function admin(): User
    {
        return User::factory()->create(['perfil' => 'administrador']);
    }

    public function test_somente_administrador_gerencia_carros(): void
    {
        foreach (['gestor', 'tecnico'] as $perfil) {
            $this->actingAs(User::factory()->create(['perfil' => $perfil]))
                ->post(route('carros.store', $this->trem), ['novo_eixos' => 4])
                ->assertForbidden();
        }
        $this->assertSame(0, Carro::count());
    }

    public function test_gera_composicao_com_codigos_e_eixos_no_padrao(): void
    {
        $this->actingAs($this->admin())
            ->post(route('carros.gerar', $this->trem), ['quantidade' => 6, 'eixos_por_carro' => 4])
            ->assertRedirect(route('trens.edit', $this->trem) . '#carros')
            ->assertSessionHasNoErrors();

        $carros = Carro::where('trem_id', $this->trem->id)->orderBy('posicao')->get();
        $this->assertSame(['T011', 'T012', 'T013', 'T014', 'T015', 'T016'], $carros->pluck('codigo')->all());
        $this->assertSame([1, 2, 3, 4, 5, 6], $carros->pluck('posicao')->all());
        $this->assertSame(24, Eixo::count());
        $this->assertSame([1, 2, 3, 4], $carros->first()->eixos()->orderBy('numero')->pluck('numero')->all());

        // A tela de edição lista os carros gerados.
        $this->get(route('trens.edit', $this->trem))
            ->assertOk()->assertSee('Carros do trem T01')->assertSee('T016')
            ->assertSee('a partir da posição 7', false);
    }

    public function test_adiciona_carro_na_proxima_posicao_com_codigo_sugerido_ou_informado(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('carros.gerar', $this->trem), ['quantidade' => 2, 'eixos_por_carro' => 4]);

        $this->actingAs($admin)
            ->post(route('carros.store', $this->trem), ['novo_eixos' => 2])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->post(route('carros.store', $this->trem), ['novo_codigo' => 'REBOQUE', 'novo_descricao' => 'Carro reboque', 'novo_eixos' => 4])
            ->assertSessionHasNoErrors();

        $terceiro = Carro::where('trem_id', $this->trem->id)->where('posicao', 3)->first();
        $this->assertSame('T013', $terceiro->codigo);
        $this->assertSame(2, $terceiro->eixos()->count());
        $this->assertDatabaseHas('carros', ['trem_id' => $this->trem->id, 'posicao' => 4, 'codigo' => 'REBOQUE', 'descricao' => 'Carro reboque']);
    }

    public function test_rejeita_codigo_repetido_e_valores_invalidos(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('carros.store', $this->trem), ['novo_eixos' => 4]);

        foreach ([
            ['novo_codigo' => 'T011', 'novo_eixos' => 4],
            ['novo_eixos' => 0],
            ['novo_eixos' => 9],
        ] as $dados) {
            $this->actingAs($admin)->post(route('carros.store', $this->trem), $dados)->assertSessionHasErrors(null, null, 'carros');
        }

        // A geração não pode reutilizar um código já usado manualmente.
        $this->actingAs($admin)->post(route('carros.store', $this->trem), ['novo_codigo' => 'T013', 'novo_eixos' => 4]);
        $this->actingAs($admin)->post(route('carros.gerar', $this->trem), ['quantidade' => 3, 'eixos_por_carro' => 4])
            ->assertSessionHasErrors('carros', null, 'carros');

        $this->assertSame(2, Carro::count());
        $this->assertSame(8, Eixo::count());
    }

    public function test_edita_codigo_descricao_e_situacao(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('carros.gerar', $this->trem), ['quantidade' => 2, 'eixos_por_carro' => 4]);
        $carro = Carro::where('codigo', 'T011')->first();

        $this->actingAs($admin)
            ->put(route('carros.update', $carro), ['codigo' => 'T01A', 'descricao' => 'Cabine', 'ativo' => 0])
            ->assertSessionHasNoErrors();
        $carro->refresh();
        $this->assertSame('T01A', $carro->codigo);
        $this->assertSame('Cabine', $carro->descricao);
        $this->assertFalse($carro->ativo);
        $this->assertSame(1, $carro->posicao);

        $this->actingAs($admin)
            ->put(route('carros.update', $carro), ['codigo' => 'T012', 'ativo' => 1])
            ->assertSessionHasErrors('codigo', null, 'carros');
    }

    public function test_exclui_somente_carro_sem_uso(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('carros.gerar', $this->trem), ['quantidade' => 2, 'eixos_por_carro' => 4]);
        [$livre, $ocupado] = Carro::orderBy('posicao')->get();

        $rodeiro = Rodeiro::create(['numero_serie' => 'RD-T', 'status' => 'instalado']);
        InstalacaoRodeiro::create([
            'eixo_id' => $ocupado->eixos()->first()->id, 'rodeiro_id' => $rodeiro->id, 'data_instalacao' => '2026-12-01',
        ]);

        $this->actingAs($admin)->delete(route('carros.destroy', $ocupado))
            ->assertSessionHasErrors('exclusao', null, 'carros');
        $this->assertModelExists($ocupado);

        $this->actingAs($admin)->delete(route('carros.destroy', $livre))->assertSessionHasNoErrors();
        $this->assertModelMissing($livre);
        $this->assertSame(0, Eixo::where('carro_id', $livre->id)->count());
    }
}
