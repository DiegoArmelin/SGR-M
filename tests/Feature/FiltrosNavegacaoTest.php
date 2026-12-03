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
use Database\Seeders\MotivosRetiradaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Filtros de pendências e indicadores, setas de navegação e período do histórico. */
class FiltrosNavegacaoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MotivosRetiradaSeeder::class);
    }

    /** Cria uma posição com rodeiro e motor instalados. */
    private function posicao(string $frota, string $trem, int $carroPosicao, string $sufixo, array $condicao = []): array
    {
        $f = Frota::firstOrCreate(['codigo' => $frota]);
        $t = Trem::firstOrCreate(['codigo' => $trem], ['frota_id' => $f->id]);
        $c = Carro::firstOrCreate(['codigo' => $trem . $carroPosicao], ['trem_id' => $t->id, 'posicao' => $carroPosicao]);
        $e = Eixo::firstOrCreate(['carro_id' => $c->id, 'numero' => 1]);
        $r = Rodeiro::create(array_merge(['numero_serie' => 'RD-' . $sufixo, 'status' => 'instalado'], $condicao));
        $m = Motor::create(['numero_serie' => 'MT-' . $sufixo, 'status' => 'instalado']);
        InstalacaoRodeiro::create(['eixo_id' => $e->id, 'rodeiro_id' => $r->id, 'data_instalacao' => '2026-01-01']);
        InstalacaoMotor::create(['eixo_id' => $e->id, 'motor_id' => $m->id, 'data_instalacao' => '2026-01-01']);

        return compact('f', 't', 'c', 'e', 'r', 'm');
    }

    private function pendencia(array $p, string $tipo, string $prioridade, string $situacao = 'aberta', ?string $criadaEm = null): PendenciaEquipamento
    {
        $pendencia = PendenciaEquipamento::create([
            'eixo_id' => $p['e']->id,
            'rodeiro_id' => $tipo === 'rodeiro' ? $p['r']->id : null,
            'motor_id' => $tipo === 'motor' ? $p['m']->id : null,
            'motivo_retirada_id' => MotivoRetirada::where('tipo_equipamento', $tipo)->value('id'),
            'descricao' => 'Ocorrência',
            'prioridade' => $prioridade,
            'situacao' => $situacao,
            'registrado_por' => User::factory()->create(['perfil' => 'tecnico'])->id,
        ]);
        if ($criadaEm) {
            $pendencia->forceFill(['created_at' => $criadaEm])->save();
        }

        return $pendencia;
    }

    public function test_pendencias_filtram_por_localizacao_prioridade_serie_e_data(): void
    {
        $a = $this->posicao('I', 'I01', 1, 'A');
        $b = $this->posicao('J', 'J26', 1, 'B');
        $this->pendencia($a, 'rodeiro', 'critica', 'aberta', '2026-10-05 10:00:00');
        $this->pendencia($a, 'motor', 'baixa', 'aberta', '2026-11-10 10:00:00');
        $this->pendencia($b, 'rodeiro', 'alta', 'resolvida', '2026-11-15 10:00:00');

        $this->actingAs(User::factory()->create(['perfil' => 'gestor']));

        $total = fn (array $filtros) => $this->get(route('pendencias.index', $filtros))
            ->assertOk()->viewData('pendencias')->total();

        $this->assertSame(3, $total([]));
        $this->assertSame(2, $total(['frota' => 'I']));
        $this->assertSame(1, $total(['trem' => 'J26']));
        $this->assertSame(2, $total(['carro' => 'I011']));
        $this->assertSame(1, $total(['prioridade' => 'critica']));
        $this->assertSame(1, $total(['serie' => 'MT-A']));
        $this->assertSame(2, $total(['inicio' => '2026-11-01']));
        $this->assertSame(1, $total(['inicio' => '2026-11-01', 'fim' => '2026-11-12']));
        $this->assertSame(1, $total(['frota' => 'I', 'tipo' => 'motor']));

        $this->get(route('pendencias.index', ['inicio' => '2026-11-20', 'fim' => '2026-11-01']))
            ->assertSessionHasErrors('fim');
    }

    public function test_ranking_tem_paginacao_independente_por_tabela(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $p = $this->posicao('I', 'I' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 1, 'R' . $i, [
                'periodicidade' => 100 + $i,
            ]);
            $this->pendencia($p, 'rodeiro', 'alta');
        }

        $this->actingAs(User::factory()->create(['perfil' => 'gestor']));

        $resposta = $this->get(route('ranking.index', ['p_pagina' => 2]))->assertOk()
            ->assertSee('Próxima página', false)
            ->assertViewHas('pendencias', fn ($v) => $v->count() === 2 && $v->currentPage() === 2)
            ->assertViewHas('periodicidades', fn ($v) => $v->count() === 10 && $v->currentPage() === 1);

        // A posição continua a partir da página atual (11º, 12º).
        $this->get(route('ranking.index', ['r_pagina' => 2]))
            ->assertSee('11º')->assertSee('12º');

        // O link de página preserva os filtros de outras tabelas.
        $this->get(route('ranking.index', ['d_frota' => 'I']))
            ->assertViewHas('pendencias', fn ($v) => str_contains($v->nextPageUrl(), 'd_frota=I'));
    }

    public function test_consulta_hierarquica_exibe_setas_de_carro_e_trem(): void
    {
        $a = $this->posicao('I', 'I01', 1, 'A');
        $b = $this->posicao('I', 'I01', 2, 'B');
        $this->posicao('I', 'I02', 2, 'C');

        $this->actingAs(User::factory()->create(['perfil' => 'tecnico']))
            ->get(route('equipamentos.hierarquica', [
                'frota_id' => $a['f']->id, 'trem_id' => $a['t']->id, 'carro_id' => $b['c']->id,
            ]))
            ->assertOk()
            ->assertViewHas('navegacao', fn ($n) => $n['carroAnterior']?->codigo === 'I011'
                && $n['carroProximo'] === null
                && $n['tremProximo']['trem']->codigo === 'I02'
                && $n['tremProximo']['carro']?->codigo === 'I022')
            ->assertSee('Carro I011')
            ->assertSee('Trem I02');
    }

    public function test_indicadores_filtram_por_trem_e_tipo(): void
    {
        $a = $this->posicao('I', 'I01', 1, 'A', ['periodicidade' => 120]);
        $this->posicao('I', 'I02', 1, 'B', ['periodicidade' => 50]);
        $this->pendencia($a, 'motor', 'critica');

        $this->actingAs(User::factory()->create(['perfil' => 'gestor']));

        $this->get(route('dashboard.gerencial', ['trem' => 'I01']))->assertOk()
            ->assertViewHas('dados', fn ($d) => $d['instalados']['rodeiro'] === 1
                && $d['periodicidade']['rodeiro'] === 1
                && $d['pendencias']['motor']['critica'] === 1);

        $this->get(route('dashboard.gerencial', ['trem' => 'I02']))
            ->assertViewHas('dados', fn ($d) => $d['periodicidade']['rodeiro'] === 0
                && $d['pendencias']['motor']['total'] === 0);

        $this->get(route('dashboard.gerencial', ['tipo' => 'motor']))->assertOk()
            ->assertSee('Motores — pendências críticas')
            ->assertDontSee('Rodeiros — pendências críticas');

        // Trem de outra frota é rejeitado.
        Frota::create(['codigo' => 'J']);
        $this->get(route('dashboard.gerencial', ['frota' => 'J', 'trem' => 'I01']))
            ->assertSessionHasErrors('trem');
    }

    public function test_grafico_do_historico_usa_seis_meses_e_depois_o_periodo_filtrado(): void
    {
        $p = $this->posicao('I', 'I01', 1, 'A');
        $motivo = MotivoRetirada::where('tipo_equipamento', 'rodeiro')->first();
        foreach (['2024-03-10', now()->subMonth()->toDateString()] as $i => $data) {
            $rodeiro = Rodeiro::create(['numero_serie' => 'RD-HIST-' . $i, 'status' => 'inativo']);
            InstalacaoRodeiro::create([
                'eixo_id' => $p['e']->id, 'rodeiro_id' => $rodeiro->id,
                'data_instalacao' => '2023-01-01', 'data_retirada' => $data,
                'motivo_retirada_id' => $motivo->id,
            ]);
        }

        $this->actingAs(User::factory()->create(['perfil' => 'gestor']));

        // Visão inicial: seis meses, com todas as seções na mesma janela.
        $this->get(route('dashboard.historico'))->assertOk()
            ->assertSee('últimos seis meses')
            ->assertViewHas('dados', fn ($d) => count($d['meses']) === 6
                && $d['total'] === 1 && $d['periodo_filtrado'] === false);

        // Com filtro: o gráfico acompanha exatamente o período selecionado.
        $this->get(route('dashboard.historico', ['inicio' => '2024-01-01', 'fim' => '2024-12-31']))
            ->assertSee('01/2024 a 12/2024')
            ->assertViewHas('dados', fn ($d) => count($d['meses']) === 12
                && $d['meses'][2]['rodeiro'] === 1 && $d['total'] === 1);

        // Períodos longos são agrupados por ano.
        $this->get(route('dashboard.historico', ['inicio' => '2023-01-01']))
            ->assertViewHas('dados', fn ($d) => $d['agrupamento'] === 'ano' && $d['total'] === 2);

        // Filtro por tipo remove a série de motores.
        $this->get(route('dashboard.historico', ['tipo' => 'rodeiro']))
            ->assertViewHas('dados', fn ($d) => $d['tipos'] === ['rodeiro'])
            ->assertDontSee('Gráfico de rosca dos motivos de motores');
    }

    public function test_paginacao_padrao_tem_setas_estilizadas(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            Motor::create(['numero_serie' => 'MT-P' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'status' => 'estoque']);
        }

        $this->actingAs(User::factory()->create(['perfil' => 'gestor']))
            ->get(route('equipamentos.index', ['tipo' => 'motor']))
            ->assertOk()
            ->assertSee('class="pagination"', false)
            ->assertSee('Próxima página')
            ->assertSee('Última página')
            ->assertDontSee('w-5 h-5', false);
    }
}
