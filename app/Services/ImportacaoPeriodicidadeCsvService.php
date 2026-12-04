<?php

namespace App\Services;

use App\Models\Eixo;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\Motor;
use App\Models\Rodeiro;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Importa em um CSV os diâmetros e periodicidade dos rodeiros e a
 * periodicidade dos motores instalados no mesmo eixo.
 *
 * A data é comparada separadamente em cada equipamento. Uma medição antiga
 * de rodeiro não impede atualizar o motor (e vice-versa).
 * Erros de estrutura ou série inexistente revertem o lote inteiro.
 */
class ImportacaoPeriodicidadeCsvService
{
    private const MAX_LINHAS = 10000;

    private const COLUNAS = [
        'frota', 'trem', 'carro', 'posicao',
        'serie_rodeiro', 'diametro_lr', 'diametro_lo', 'periodicidade',
        'serie_motor', 'periodicidade_motor', 'data_atualizacao',
    ];

    /** @return array<string,mixed> */
    public function importar(UploadedFile $arquivo): array
    {
        $arquivoAberto = fopen($arquivo->getRealPath(), 'rb');
        if ($arquivoAberto === false) {
            $this->falhar('Não foi possível abrir o CSV informado.');
        }

        try {
            $cabecalho = fgets($arquivoAberto);
            if ($cabecalho === false) {
                $this->falhar('O arquivo CSV está vazio.');
            }

            $cabecalho = preg_replace('/^\xEF\xBB\xBF/', '', $cabecalho);
            $separador = str_contains($cabecalho, ';') ? ';' : ',';
            $colunas = array_map(
                fn ($valor) => strtolower(trim((string) $valor)),
                str_getcsv($cabecalho, $separador)
            );

            if (count($colunas) !== count(self::COLUNAS)
                || count(array_unique($colunas)) !== count(self::COLUNAS)
                || array_diff(self::COLUNAS, $colunas)) {
                $this->falhar('Cabeçalho inválido: informe as onze colunas do modelo exibido na tela.');
            }

            $indices = array_flip($colunas);
            $linhas = [];
            $series = ['rodeiro' => [], 'motor' => []];
            $linhaNumero = 1;

            // Valida todo o arquivo antes de alterar os dados.
            while (($valores = fgetcsv($arquivoAberto, 0, $separador, '"', '\\')) !== false) {
                $linhaNumero++;

                if (count($valores) === 1 && trim((string) $valores[0]) === '') {
                    continue;
                }
                if (count($linhas) >= self::MAX_LINHAS) {
                    $this->falhar('O arquivo ultrapassa 10.000 linhas de dados.');
                }
                if (count($valores) !== count($colunas)) {
                    $this->falhar("Linha {$linhaNumero}: quantidade incorreta de colunas.");
                }

                $linha = [];
                foreach (self::COLUNAS as $nome) {
                    $linha[$nome] = $this->valorCelula((string) $valores[$indices[$nome]]);
                }

                if ($linha['frota'] === '' || $linha['trem'] === ''
                    || $linha['carro'] === ''
                    || !preg_match('/^[1-9]\d*$/D', $linha['posicao'])) {
                    $this->falhar("Linha {$linhaNumero}: localização inválida.");
                }

                foreach (['rodeiro' => 'serie_rodeiro', 'motor' => 'serie_motor'] as $tipo => $campo) {
                    $serie = $linha[$campo];
                    if ($serie === '' || strlen($serie) > 50) {
                        $this->falhar("Linha {$linhaNumero}: {$campo} inválido.");
                    }
                    if (isset($series[$tipo][$serie])) {
                        $this->falhar("Linha {$linhaNumero}: série de {$tipo} repetida: {$serie}.");
                    }
                    $series[$tipo][$serie] = true;
                }

                // Campo vazio = manter o valor atual (ex.: equipamento ainda sem medição).
                foreach (['diametro_lr','diametro_lo','periodicidade','periodicidade_motor'] as $campo) {
                    $linha[$campo] = $linha[$campo] === '' ? null : $this->numero($linha[$campo], $campo, $linhaNumero);
                }

                $linha['data_atualizacao'] = $this->data($linha['data_atualizacao'], $linhaNumero);
                $linha['linha_csv'] = $linhaNumero;
                $linhas[] = $linha;
            }

            if (!$linhas) {
                $this->falhar('O CSV não contém registros.');
            }

            // Falha de cadastro em qualquer tipo impede atualizações parciais.
            foreach (['rodeiro' => Rodeiro::class, 'motor' => Motor::class] as $tipo => $modelo) {
                $informadas = array_keys($series[$tipo]);
                $existentes = $modelo::whereIn('numero_serie', $informadas)
                    ->pluck('numero_serie')->all();
                $ausentes = array_values(array_diff($informadas, $existentes));
                if ($ausentes) {
                    $this->falhar(
                        'Série de ' . $tipo . ' não cadastrada: '
                        . implode(', ', array_slice($ausentes, 0, 5))
                    );
                }
            }

            return DB::transaction(function () use ($linhas): array {
                $resultado = [
                    'linhas' => count($linhas),
                    'atualizados' => 0,
                    'ignorados_data' => 0,
                    'ignorados_posicao' => 0,
                    'detalhes' => [],
                    'rodeiros_atualizados' => 0,
                    'motores_atualizados' => 0,
                ];

                foreach ($linhas as $linha) {
                    $eixo = Eixo::query()
                        ->where('numero', (int) $linha['posicao'])
                        ->whereHas('carro', fn ($q) => $q
                            ->where('codigo', $linha['carro'])
                            ->whereHas('trem', fn ($t) => $t
                                ->where('codigo', $linha['trem'])
                                ->whereHas('frota', fn ($f) => $f
                                    ->where('codigo', $linha['frota']))))
                        ->lockForUpdate()->first();

                    if (!$eixo) {
                        $this->falhar(
                            "Posição inexistente: {$linha['frota']}/{$linha['trem']}/"
                            . "{$linha['carro']}-{$linha['posicao']}."
                        );
                    }

                    $detalhe = [
                        'linha' => $linha['linha_csv'],
                        'frota' => $linha['frota'],
                        'trem' => $linha['trem'],
                        'carro' => $linha['carro'],
                        'posicao' => $linha['posicao'],
                        'serie_rodeiro' => $linha['serie_rodeiro'],
                        'diametro_lr' => $linha['diametro_lr'],
                        'diametro_lo' => $linha['diametro_lo'],
                        'periodicidade' => $linha['periodicidade'],
                        'serie_motor' => $linha['serie_motor'],
                        'periodicidade_motor' => $linha['periodicidade_motor'],
                        'data_atualizacao' => $linha['data_atualizacao']->format('Y-m-d H:i:s'),
                    ];

                    // A ordem de bloqueio é estável: eixo → rodeiro → motor.
                    // Usa instalação ativa para proteger a posição de trocas.
                    $this->processarEquipamento(
                        $eixo->id, 'rodeiro', $linha, $detalhe, $resultado
                    );
                    $this->processarEquipamento(
                        $eixo->id, 'motor', $linha, $detalhe, $resultado
                    );

                    // Contador legado por linha: atualizada se ao menos um
                    // equipamento foi atualizado; caso contrário, ignorada.
                    $houveAtualizacao = $detalhe['status_rodeiro'] === 'atualizado'
                        || $detalhe['status_motor'] === 'atualizado';
                    $resultado[$houveAtualizacao ? 'atualizados' : 'ignorados_data'] +=
                        $houveAtualizacao ? 1 : (
                            $detalhe['status_rodeiro'] === 'ignorado_data'
                            && $detalhe['status_motor'] === 'ignorado_data' ? 1 : 0
                        );
                    if (!$houveAtualizacao && (
                        $detalhe['status_rodeiro'] === 'ignorado_posicao'
                        || $detalhe['status_motor'] === 'ignorado_posicao'
                    )) {
                        $resultado['ignorados_posicao']++;
                    }

                    $detalhe['status'] = $houveAtualizacao ? 'atualizado' : 'ignorado';
                    $detalhe['motivo'] = 'Rodeiro: ' . $detalhe['motivo_rodeiro']
                        . ' Motor: ' . $detalhe['motivo_motor'];
                    $resultado['detalhes'][] = $detalhe;
                }

                return $resultado;
            }, 3);
        } finally {
            fclose($arquivoAberto);
        }
    }

    /**
     * Aplica a condição somente se a série ainda estiver instalada naquele
     * eixo e a data informada for posterior à última medição do equipamento.
     *
     * @param array<string,mixed> $linha
     * @param array<string,mixed> $detalhe
     * @param array<string,mixed> $resultado
     */
    private function processarEquipamento(
        int $eixoId, string $tipo, array $linha, array &$detalhe, array &$resultado
    ): void {
        $rodeiro = $tipo === 'rodeiro';
        $modelo = $rodeiro ? Rodeiro::class : Motor::class;
        $instalacaoModelo = $rodeiro ? InstalacaoRodeiro::class : InstalacaoMotor::class;
        $colunaId = $rodeiro ? 'rodeiro_id' : 'motor_id';
        $colunaSerie = $rodeiro ? 'serie_rodeiro' : 'serie_motor';

        $instalacao = $instalacaoModelo::where('eixo_id', $eixoId)
            ->whereNull('data_retirada')->lockForUpdate()->first();
        $equipamento = $modelo::where('numero_serie', $linha[$colunaSerie])
            ->lockForUpdate()->firstOrFail();

        if (!$instalacao || $instalacao->{$colunaId} !== $equipamento->id) {
            $detalhe['status_' . $tipo] = 'ignorado_posicao';
            $atual = $instalacao ? $modelo::whereKey($instalacao->{$colunaId})
                ->value('numero_serie') : null;
            $detalhe['motivo_' . $tipo] = $atual
                ? "Série divergente; instalado: {$atual}."
                : 'Nenhum equipamento ativo nesta posição.';
            return;
        }

        // Somente os campos preenchidos são aplicados; vazios mantêm o valor atual.
        $valores = array_filter($rodeiro
            ? ['diametro_lr' => $linha['diametro_lr'], 'diametro_lo' => $linha['diametro_lo'], 'periodicidade' => $linha['periodicidade']]
            : ['periodicidade' => $linha['periodicidade_motor']], fn ($v) => $v !== null);

        if (!$valores) {
            $detalhe['status_' . $tipo] = 'ignorado_vazio';
            $detalhe['motivo_' . $tipo] = 'Nenhum valor informado; condição mantida.';
            return;
        }

        if ($equipamento->data_atualizacao_condicao
            && !$linha['data_atualizacao']->greaterThan($equipamento->data_atualizacao_condicao)) {
            $detalhe['status_' . $tipo] = 'ignorado_data';
            $detalhe['motivo_' . $tipo] = 'Data igual ou anterior à última atualização ('
                . $equipamento->data_atualizacao_condicao->format('d/m/Y H:i:s') . ').';
            return;
        }

        $equipamento->update($valores + ['data_atualizacao_condicao' => $linha['data_atualizacao']]);
        $detalhe['status_' . $tipo] = 'atualizado';
        $detalhe['motivo_' . $tipo] = count($valores) === ($rodeiro ? 3 : 1)
            ? 'Condição atualizada.'
            : 'Condição atualizada; campos vazios mantidos.';
        $resultado[$rodeiro ? 'rodeiros_atualizados' : 'motores_atualizados']++;
    }

    /** Ordem oficial das colunas, usada também no arquivo modelo. */
    public function colunas(): array
    {
        return self::COLUNAS;
    }

    /**
     * Linhas do arquivo modelo: posições com rodeiro E motor instalados,
     * já com as séries corretas e as condições atuais. A data sugerida é o
     * momento do download, pois só datas mais recentes atualizam os dados.
     *
     * @param array{frota?:?string,trem?:?string,carro?:?string} $filtros
     * @return \Illuminate\Support\LazyCollection<int, array<int, string>>
     */
    public function linhasModelo(array $filtros = [], ?int $limite = null)
    {
        $formatar = fn ($valor) => $valor === null ? '' : number_format((float) $valor, 2, '.', '');
        $data = now()->format('Y-m-d H:i:s');

        return DB::table('eixos as e')
            ->join('carros as c', 'c.id', '=', 'e.carro_id')
            ->join('trens as t', 't.id', '=', 'c.trem_id')
            ->join('frotas as f', 'f.id', '=', 't.frota_id')
            ->join('instalacoes_rodeiros as ir', fn ($j) => $j->on('ir.eixo_id', '=', 'e.id')->whereNull('ir.data_retirada'))
            ->join('instalacoes_motores as im', fn ($j) => $j->on('im.eixo_id', '=', 'e.id')->whereNull('im.data_retirada'))
            ->join('rodeiros as r', 'r.id', '=', 'ir.rodeiro_id')
            ->join('motores as m', 'm.id', '=', 'im.motor_id')
            ->when($filtros['frota'] ?? null, fn ($q, $v) => $q->where('f.codigo', $v))
            ->when($filtros['trem'] ?? null, fn ($q, $v) => $q->where('t.codigo', $v))
            ->when($filtros['carro'] ?? null, fn ($q, $v) => $q->where('c.codigo', $v))
            ->orderBy('f.codigo')->orderBy('t.codigo')->orderBy('c.posicao')->orderBy('e.numero')
            ->when($limite, fn ($q, $v) => $q->limit($v))
            ->select([
                'f.codigo as frota', 't.codigo as trem', 'c.codigo as carro', 'e.numero as posicao',
                'r.numero_serie as serie_rodeiro', 'r.diametro_lr', 'r.diametro_lo', 'r.periodicidade',
                'm.numero_serie as serie_motor', 'm.periodicidade as periodicidade_motor',
            ])
            ->cursor()
            ->map(fn ($l) => [
                $l->frota, $l->trem, $l->carro, (string) $l->posicao,
                $l->serie_rodeiro, $formatar($l->diametro_lr), $formatar($l->diametro_lo), $formatar($l->periodicidade),
                $l->serie_motor, $formatar($l->periodicidade_motor), $data,
            ]);
    }

    /**
     * Célula do modelo protegida como texto no Excel: ="valor".
     * Sem isso o Excel converte a data (ex.: 04/12/2026 10:00), remove zeros
     * à esquerda e altera decimais ao salvar, e o arquivo deixa de ser aceito.
     * Ao salvar como CSV, o Excel grava apenas o valor exibido.
     */
    public function celulaTextoExcel(string $valor): string
    {
        return $valor === '' ? '' : '="' . str_replace('"', '""', $valor) . '"';
    }

    /** Valor da célula, aceitando também o modelo baixado sem edição (="valor"). */
    private function valorCelula(string $valor): string
    {
        $valor = trim($valor);
        if (preg_match('/^="(.*)"$/sD', $valor, $partes)) {
            $valor = trim(str_replace('""', '"', $partes[1]));
        }
        return $valor;
    }

    /**
     * Data da medição. Além do formato oficial (AAAA-MM-DD HH:MM:SS), aceita
     * o formato em que o Excel em português grava datas ao salvar o CSV
     * (DD/MM/AAAA HH:MM, com ou sem segundos). Sem horário, vale 00:00:00.
     */
    private function data(string $valor, int $linha): Carbon
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2})(?::(\d{2}))?)?$/D', $valor, $p)) {
            [$ano, $mes, $dia] = [(int) $p[1], (int) $p[2], (int) $p[3]];
        } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})(?: (\d{1,2}):(\d{2})(?::(\d{2}))?)?$/D', $valor, $p)) {
            [$dia, $mes, $ano] = [(int) $p[1], (int) $p[2], (int) $p[3]];
        } else {
            $this->falhar("Linha {$linha}: data inválida; use AAAA-MM-DD HH:MM:SS ou DD/MM/AAAA HH:MM.");
        }

        $hora = (int) ($p[4] ?? 0);
        $minuto = (int) ($p[5] ?? 0);
        $segundo = (int) ($p[6] ?? 0);
        if (!checkdate($mes, $dia, $ano) || $hora > 23 || $minuto > 59 || $segundo > 59) {
            $this->falhar("Linha {$linha}: data inexistente.");
        }

        return Carbon::create($ano, $mes, $dia, $hora, $minuto, $segundo);
    }

    private function numero(string $valor, string $campo, int $linha): string
    {
        $normalizado = str_replace(',', '.', trim($valor));
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $normalizado)
            || (float) $normalizado > (str_starts_with($campo, 'periodicidade') ? 999.99 : 9999.99)) {
            $this->falhar("Linha {$linha}: {$campo} inválido.");
        }
        return number_format((float) $normalizado, 2, '.', '');
    }

    private function falhar(string $mensagem): never
    {
        throw ValidationException::withMessages(['arquivo' => $mensagem]);
    }
}
