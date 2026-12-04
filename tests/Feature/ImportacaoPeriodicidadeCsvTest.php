<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoRodeiro;
use App\Models\InstalacaoMotor;
use App\Models\Motor;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Verifica a importação das condições por frota/trem/carro/eixo e série.
 * Os testes não tocam no MySQL local: utilizam o banco de testes isolado.
 */
class ImportacaoPeriodicidadeCsvTest extends TestCase
{
    use RefreshDatabase;

    private const CABECALHO = 'frota;trem;carro;posicao;serie_rodeiro;diametro_lr;diametro_lo;periodicidade;serie_motor;periodicidade_motor;data_atualizacao';

    private function csv(string $linhas): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'condicoes.csv', self::CABECALHO . "\n" . $linhas
        );
    }

    /** Simula um carro com dois eixos e rodeiros em instalação ativa. */
    private function preparar(): array
    {
        $frota = Frota::create(['codigo' => 'I']);
        $trem = Trem::create(['frota_id' => $frota->id, 'codigo' => 'I01']);
        $carro = Carro::create(['trem_id' => $trem->id, 'codigo' => 'I011', 'posicao' => 1]);
        $primeiro = Rodeiro::create(['numero_serie' => 'RD-001', 'status' => 'instalado']);
        $segundo = Rodeiro::create(['numero_serie' => 'RD-002', 'status' => 'instalado']);
        $motor1 = Motor::create(['numero_serie' => 'MT-001', 'status' => 'instalado']);
        $motor2 = Motor::create(['numero_serie' => 'MT-002', 'status' => 'instalado']);

        foreach ([1 => $primeiro, 2 => $segundo] as $posicao => $rodeiro) {
            $eixo = Eixo::create(['carro_id' => $carro->id, 'numero' => $posicao]);
            InstalacaoRodeiro::create([
                'eixo_id' => $eixo->id,
                'rodeiro_id' => $rodeiro->id,
                'data_instalacao' => '2026-01-01',
            ]);
            InstalacaoMotor::create([
                'eixo_id' => $eixo->id,
                'motor_id' => $posicao === 1 ? $motor1->id : $motor2->id,
                'data_instalacao' => '2026-01-01',
            ]);
        }

        return compact('primeiro', 'segundo', 'motor1', 'motor2');
    }

    private function administrador(): User
    {
        return User::factory()->create(['perfil' => 'administrador']);
    }

    public function test_apenas_administrador_pode_importar(): void
    {
        $this->get(route('importacoes.periodicidade.create'))
            ->assertRedirect(route('login'));

        foreach (['tecnico', 'gestor'] as $perfil) {
            $usuario = User::factory()->create(['perfil' => $perfil]);
            $this->actingAs($usuario)
                ->get(route('importacoes.periodicidade.create'))->assertForbidden();
            $this->actingAs($usuario)
                ->post(route('importacoes.periodicidade.store'), [
                    'arquivo' => $this->csv("I;I01;I011;1;RD-001;825.1;825.2;95;MT-001;107.00;2026-11-21 12:00:00\n"),
                ])->assertForbidden();
        }
    }

    public function test_atualiza_periodicidade_e_ambos_diametros_em_um_unico_lote(): void
    {
        $r = $this->preparar();
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;825,40;825,85;95,50;MT-001;107.00;2026-11-21 12:00:00\n"
                . "I;I01;I011;2;RD-002;823.20;823.70;110.25;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertRedirect(route('importacoes.periodicidade.create'))
          ->assertSessionHas('success');

        $this->assertSame('825.40', $r['primeiro']->fresh()->diametro_lr);
        $this->assertSame('825.85', $r['primeiro']->fresh()->diametro_lo);
        $this->assertSame('95.50', $r['primeiro']->fresh()->periodicidade);
        $this->assertSame('823.20', $r['segundo']->fresh()->diametro_lr);
        $this->assertSame('110.25', $r['segundo']->fresh()->periodicidade);
        $this->assertSame('2026-11-21 12:00:00',
            $r['primeiro']->fresh()->data_atualizacao_condicao->format('Y-m-d H:i:s'));
    }

    /** CSV salvo pelo Excel em português grava a data como DD/MM/AAAA HH:MM. */
    public function test_aceita_data_no_formato_salvo_pelo_excel(): void
    {
        $r = $this->preparar();
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;773.53;772.97;58.26;MT-001;111.30;23/11/2026 12:00\n"
                . "I;I01;I011;2;RD-002;773.53;772.97;58.26;MT-002;111.30;5/12/2026 8:30:15\n"
            ),
        ])->assertRedirect(route('importacoes.periodicidade.create'))
          ->assertSessionHasNoErrors();

        $this->assertSame('2026-11-23 12:00:00',
            $r['primeiro']->fresh()->data_atualizacao_condicao->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-05 08:30:15',
            $r['motor2']->fresh()->data_atualizacao_condicao->format('Y-m-d H:i:s'));
        $this->assertSame('773.53', $r['primeiro']->fresh()->diametro_lr);
    }

    public function test_ignora_medicao_anterior_ou_igual_sem_alterar_valores(): void
    {
        $r = $this->preparar();
        $r['primeiro']->update([
            'diametro_lr' => 810,
            'diametro_lo' => 811,
            'periodicidade' => 88,
            'data_atualizacao_condicao' => '2026-11-21 12:00:00',
        ]);
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;740;740;120;MT-001;107.00;2026-11-21 12:00:00\n"
                . "I;I01;I011;2;RD-002;828;829;90;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        $this->assertSame('810.00', $r['primeiro']->fresh()->diametro_lr);
        $this->assertSame('88.00', $r['primeiro']->fresh()->periodicidade);
        $this->assertSame('828.00', $r['segundo']->fresh()->diametro_lr);
    }

    public function test_nova_medicao_substitui_a_condicao_antiga(): void
    {
        $r = $this->preparar();
        $r['primeiro']->update([
            'periodicidade' => 70,
            'data_atualizacao_condicao' => '2026-11-20 10:00:00',
        ]);

        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;801;802;110;MT-001;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        $this->assertSame('110.00', $r['primeiro']->fresh()->periodicidade);
    }

    public function test_ignora_serie_que_ja_nao_esta_na_posicao(): void
    {
        $r = $this->preparar();
        // A série RD-002 ainda existe, mas pertence ao eixo 2, não ao 1.
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-002;750;750;115;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        $this->assertNull($r['segundo']->fresh()->diametro_lr);
    }

    public function test_erro_de_serie_ou_posicao_reverte_o_lote(): void
    {
        $r = $this->preparar();
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;800;801;90;MT-001;107.00;2026-11-21 12:00:00\n"
                . "I;I01;I011;99;RD-002;800;801;90;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHasErrors('arquivo');

        $this->assertNull($r['primeiro']->fresh()->periodicidade);
    }

    public function test_serie_desconhecida_e_rejeitada_antes_de_gravar(): void
    {
        $r = $this->preparar();
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;800;801;90;MT-001;107.00;2026-11-21 12:00:00\n"
                . "I;I01;I011;2;RD-DESCONHECIDO;800;801;90;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHasErrors('arquivo');

        $this->assertNull($r['primeiro']->fresh()->periodicidade);
    }

    /** Campo vazio mantém o valor atual; equipamento sem nenhum valor é ignorado. */
    public function test_campos_vazios_mantem_valor_atual(): void
    {
        $r = $this->preparar();
        $r['primeiro']->update(['diametro_lr' => 810, 'diametro_lo' => 811, 'periodicidade' => 40]);
        $r['motor2']->update(['periodicidade' => 30, 'data_atualizacao_condicao' => '2026-01-01 00:00:00']);

        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                // Rodeiro 1: só o diâmetro LO informado. Motor 1 sem medição: vazio.
                "I;I01;I011;1;RD-001;;805.50;;MT-001;;2026-11-21 12:00:00\n"
                // Rodeiro 2 sem nenhuma medição; motor 2 atualiza a periodicidade.
                . "I;I01;I011;2;RD-002;;;;MT-002;55;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $primeiro = $r['primeiro']->fresh();
        $this->assertSame('810.00', $primeiro->diametro_lr);
        $this->assertSame('805.50', $primeiro->diametro_lo);
        $this->assertSame('40.00', $primeiro->periodicidade);
        $this->assertSame('2026-11-21 12:00:00', $primeiro->data_atualizacao_condicao->format('Y-m-d H:i:s'));

        // Sem nenhum valor, a condição e a data ficam como estavam.
        $this->assertNull($r['segundo']->fresh()->diametro_lr);
        $this->assertNull($r['segundo']->fresh()->data_atualizacao_condicao);
        $this->assertNull($r['motor1']->fresh()->data_atualizacao_condicao);
        $this->assertSame('55.00', $r['motor2']->fresh()->periodicidade);

        $this->get(route('importacoes.periodicidade.create'))
            ->assertSee('Condição atualizada; campos vazios mantidos.')
            ->assertSee('Nenhum valor informado; condição mantida.');
    }

    public function test_dados_invalidos_ou_duplicados_sao_rejeitados(): void
    {
        $r = $this->preparar();
        $admin = $this->administrador();

        foreach ([
            "I;I01;I011;1;RD-001;abc;820;90;MT-001;107.00;2026-11-21 12:00:00\n",
            "I;I01;I011;1;RD-001;820;820;90;MT-001;107.00;2026-02-30 12:00:00\n",
            "I;I01;I011;1;RD-001;820;820;90;MT-001;107.00;30/02/2026 12:00\n",
            "I;I01;I011;1;RD-001;820;820;90;MT-001;107.00;21/11/2026 25:00\n",
            "I;I01;I011;1;RD-001;820;820;90;MT-001;107.00;11-21-2026 12:00\n",
            "I;I01;I011;1;RD-001;820;820;90;MT-001;107.00;2026-11-21 12:00:00\n"
                . "I;I01;I011;2;RD-001;820;820;90;MT-001;107.00;2026-11-21 12:00:00\n",
        ] as $conteudo) {
            $this->actingAs($admin)->post(route('importacoes.periodicidade.store'), [
                'arquivo' => $this->csv($conteudo),
            ])->assertSessionHasErrors('arquivo');
        }

        $this->assertNull($r['primeiro']->fresh()->periodicidade);
    }

    /** Cada linha é apresentada com resultado e justificativa específica. */
    public function test_relatorio_mostra_atualizados_e_ignorados_com_motivos(): void
    {
        $r = $this->preparar();

        // Um rodeiro já possui data igual à informada e deve ser ignorado.
        $r['segundo']->update([
            'periodicidade' => 60,
            'data_atualizacao_condicao' => '2026-11-21 12:00:00',
        ]);

        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;825;826;95;MT-001;107.00;2026-11-21 12:00:00\n"
                . "I;I01;I011;2;RD-002;810;811;100;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertRedirect(route('importacoes.periodicidade.create'));

        $this->get(route('importacoes.periodicidade.create'))
            ->assertOk()
            ->assertSee('Resultado detalhado da última importação')
            ->assertSee('RD-001')
            ->assertSee('RD-002')
            ->assertSee('Atualizado')
            ->assertSee('Ignorado')
            ->assertSee('Data igual ou anterior à última atualização')
            ->assertSee('Exportar relatório CSV');

        // A data antiga e a periodicidade original não são sobrescritas.
        $this->assertSame('60.00', $r['segundo']->fresh()->periodicidade);
    }

    /** Divergência de posição identifica o rodeiro efetivamente instalado. */
    public function test_relatorio_indica_serie_instalada_quando_divergente(): void
    {
        $this->preparar();
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-002;800;801;90;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        $this->get(route('importacoes.periodicidade.create'))
            ->assertOk()
            ->assertSee('Série divergente')
            ->assertSee('RD-001');
    }

    /** O CSV exportado contém todas as linhas com status e motivo. */
    public function test_exporta_relatorio_csv_da_sessao(): void
    {
        $this->preparar();
        $admin = $this->administrador();

        // Sem importação na sessão: volta à tela com aviso, sem página de erro.
        $this->actingAs($admin)->get(route('importacoes.periodicidade.exportar'))
            ->assertRedirect(route('importacoes.periodicidade.create'))
            ->assertSessionHas('aviso');
        $this->get(route('importacoes.periodicidade.create'))
            ->assertOk()->assertSee('O relatório da importação não está disponível');

        $this->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;825;826;95;MT-001;107.00;2026-11-21 12:00:00\n"
                . "I;I01;I011;1;RD-002;825;826;95;MT-002;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        $response = $this->get(route('importacoes.periodicidade.exportar'));
        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // StreamedResponse gera conteúdo apenas quando o callback é executado.
        ob_start();
        $response->baseResponse->sendContent();
        $conteudo = ob_get_clean();

        $this->assertStringContainsString('serie_rodeiro', $conteudo);
        $this->assertStringContainsString('RD-001', $conteudo);
        $this->assertStringContainsString('RD-002', $conteudo);
        $this->assertStringContainsString('ignorado', $conteudo);
        $this->assertStringContainsString('atualizado', $conteudo);
    }

    /** Um usuário distinto não recebe relatório de outra sessão. */
    public function test_outro_usuario_nao_acessa_resultado_de_importacao_alheio(): void
    {
        $this->preparar();
        $admin = $this->administrador();
        $this->actingAs($admin)->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;825;826;95;MT-001;107.00;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        // Perfil técnico continua sem acesso, mesmo que a sessão tenha o token.
        $tecnico = User::factory()->create(['perfil' => 'tecnico']);
        $this->actingAs($tecnico)
            ->get(route('importacoes.periodicidade.exportar'))->assertForbidden();
    }


    /** Uma linha processa simultaneamente roda e motor, mas as datas são independentes. */
    public function test_motor_pode_atualizar_quando_rodeiro_tem_medicao_mais_recente(): void
    {
        $dados = $this->preparar();
        $dados['primeiro']->update([
            'periodicidade' => 90,
            'data_atualizacao_condicao' => '2026-11-22 13:00:00',
        ]);

        $admin = $this->administrador();
        $this->actingAs($admin)->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;800;801;120;MT-001;112;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        $this->assertSame('90.00', $dados['primeiro']->fresh()->periodicidade);
        $this->assertSame('112.00', $dados['motor1']->fresh()->periodicidade);
        $this->get(route('importacoes.periodicidade.create'))
            ->assertSee('Rodeiro')
            ->assertSee('Motor')
            ->assertSee('Data igual ou anterior');
    }

    /** Motor já removido é ignorado, enquanto o rodeiro pode ser atualizado. */
    public function test_motor_com_serie_divergente_na_posicao_e_ignorado(): void
    {
        $dados = $this->preparar();
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;800;801;101;MT-002;115;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHas('success');

        $this->assertSame('101.00', $dados['primeiro']->fresh()->periodicidade);
        $this->assertNull($dados['motor2']->fresh()->periodicidade);
        $this->get(route('importacoes.periodicidade.create'))
            ->assertSee('Série divergente');
    }

    /** Série inexistente de motor rejeita todo o arquivo, inclusive o rodeiro válido. */
    public function test_motor_inexistente_rejeita_o_lote_inteiro(): void
    {
        $dados = $this->preparar();
        $this->actingAs($this->administrador())->post(route('importacoes.periodicidade.store'), [
            'arquivo' => $this->csv(
                "I;I01;I011;1;RD-001;800;801;105;MT-INEXISTENTE;110;2026-11-21 12:00:00\n"
            ),
        ])->assertSessionHasErrors('arquivo');

        $this->assertNull($dados['primeiro']->fresh()->periodicidade);
        $this->assertNull($dados['motor1']->fresh()->periodicidade);
    }

    /** Motor e rodeiro só atualizam novamente com data posterior à registrada. */
    public function test_reimportacao_com_mesma_data_nao_altera_motor(): void
    {
        $dados = $this->preparar();
        $conteudo = "I;I01;I011;1;RD-001;800;801;104;MT-001;114;2026-11-21 12:00:00\n";
        $admin = $this->administrador();
        foreach ([1, 2] as $vez) {
            $this->actingAs($admin)->post(route('importacoes.periodicidade.store'), [
                'arquivo' => $this->csv($conteudo),
            ])->assertSessionHas('success');
        }
        $this->assertSame('104.00', $dados['primeiro']->fresh()->periodicidade);
        $this->assertSame('114.00', $dados['motor1']->fresh()->periodicidade);
        $this->get(route('importacoes.periodicidade.create'))->assertSee('Data igual ou anterior');
    }

}
