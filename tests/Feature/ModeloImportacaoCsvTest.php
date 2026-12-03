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
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Download do CSV modelo e importação do próprio modelo baixado. */
class ModeloImportacaoCsvTest extends TestCase
{
    use RefreshDatabase;

    private const CABECALHO = 'frota;trem;carro;posicao;serie_rodeiro;diametro_lr;diametro_lo;periodicidade;serie_motor;periodicidade_motor;data_atualizacao';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['I' => 'I01', 'J' => 'J26'] as $codigoFrota => $codigoTrem) {
            $frota = Frota::create(['codigo' => $codigoFrota]);
            $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => $codigoTrem]);
            $carro = Carro::create(['trem_id' => $trem->id, 'codigo' => $codigoTrem . '1', 'posicao' => 1]);
            foreach ([1, 2] as $numero) {
                $eixo = Eixo::create(['carro_id' => $carro->id, 'numero' => $numero]);
                $rodeiro = Rodeiro::create([
                    'numero_serie' => "RD-{$codigoTrem}-{$numero}", 'status' => 'instalado',
                    'diametro_lr' => 800, 'diametro_lo' => 801, 'periodicidade' => 50,
                    'data_atualizacao_condicao' => '2026-01-01 00:00:00',
                ]);
                $motor = Motor::create([
                    'numero_serie' => "MT-{$codigoTrem}-{$numero}", 'status' => 'instalado',
                    'periodicidade' => 40, 'data_atualizacao_condicao' => '2026-01-01 00:00:00',
                ]);
                InstalacaoRodeiro::create(['eixo_id' => $eixo->id, 'rodeiro_id' => $rodeiro->id, 'data_instalacao' => '2026-01-01']);
                InstalacaoMotor::create(['eixo_id' => $eixo->id, 'motor_id' => $motor->id, 'data_instalacao' => '2026-01-01']);
            }
        }
    }

    /** @return array<int, string> linhas do CSV baixado, sem o BOM */
    private function baixar(array $parametros): array
    {
        $resposta = $this->get(route('importacoes.periodicidade.modelo', $parametros))->assertOk();
        $this->assertStringContainsString('text/csv', $resposta->headers->get('Content-Type'));
        $this->assertStringContainsString('SGRM_modelo_importacao_', $resposta->headers->get('Content-Disposition'));

        $conteudo = $resposta->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $conteudo);

        return array_values(array_filter(explode("\n", substr($conteudo, 3))));
    }

    public function test_somente_administrador_baixa_o_modelo(): void
    {
        $this->get(route('importacoes.periodicidade.modelo'))->assertRedirect(route('login'));

        foreach (['gestor', 'tecnico'] as $perfil) {
            $this->actingAs(User::factory()->create(['perfil' => $perfil]))
                ->get(route('importacoes.periodicidade.modelo'))->assertForbidden();
        }

        $this->actingAs(User::factory()->create(['perfil' => 'administrador']))
            ->get(route('importacoes.periodicidade.create'))
            ->assertOk()
            ->assertSee('Baixar arquivo modelo')
            ->assertSee(route('importacoes.periodicidade.modelo', ['modelo' => 'exemplo']), false);
    }

    public function test_modelo_exemplo_e_preenchido_tem_formato_da_importacao(): void
    {
        $this->actingAs(User::factory()->create(['perfil' => 'administrador']));

        $exemplo = $this->baixar(['modelo' => 'exemplo']);
        $this->assertSame(self::CABECALHO, $exemplo[0]);
        $this->assertCount(2, $exemplo);

        $todos = $this->baixar([]);
        $this->assertCount(5, $todos);
        $this->assertStringStartsWith('I;I01;I011;1;RD-I01-1;800.00;801.00;50.00;MT-I01-1;40.00;', $todos[1]);

        $frotaJ = $this->baixar(['frota' => 'J']);
        $this->assertCount(3, $frotaJ);
        $this->assertStringStartsWith('J;J26;', $frotaJ[1]);
    }

    public function test_modelo_baixado_pode_ser_editado_e_importado(): void
    {
        $this->actingAs(User::factory()->create(['perfil' => 'administrador']));

        $linhas = $this->baixar(['trem' => 'I01']);
        // Simula a pessoa ajustando a medição do primeiro rodeiro.
        $linhas[1] = str_replace(';800.00;801.00;50.00;', ';790.25;791.00;101.50;', $linhas[1]);

        $arquivo = UploadedFile::fake()->createWithContent('modelo.csv', implode("\n", $linhas));
        $this->post(route('importacoes.periodicidade.store'), ['arquivo' => $arquivo])
            ->assertRedirect()->assertSessionHasNoErrors();

        $rodeiro = Rodeiro::where('numero_serie', 'RD-I01-1')->first();
        $this->assertSame('790.25', $rodeiro->diametro_lr);
        $this->assertSame('101.50', $rodeiro->periodicidade);
    }
}
