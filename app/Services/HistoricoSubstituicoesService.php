<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Consolida movimentações registradas nas tabelas de instalações.
 *
 * Filtros de data, localização, tipo e defeito aplicam-se igualmente à série
 * temporal, aos motivos e à distribuição por frota. Gráficos usam dados
 * agregados, evitando consultar centenas de linhas individualmente na Blade.
 *
 * Período do gráfico temporal:
 * - sem datas: últimos seis meses até o mês atual (visão inicial);
 * - com datas: exatamente o intervalo filtrado (somente início → até hoje;
 *   somente fim → seis meses até a data final).
 * Intervalos acima de 24 meses são agrupados por ano para manter a leitura.
 */
class HistoricoSubstituicoesService
{
    private const MESES_PADRAO = 6;
    private const LIMITE_MENSAL = 24;

    /**
     * @param array{inicio?:?string,fim?:?string,frota?:?string,trem?:?string,carro?:?string,tipo?:?string,motivo_id?:?int} $filtros
     * @return array<string,mixed>
     */
    public function consultar(array $filtros): array
    {
        $inicio = $filtros['inicio'] ?? null;
        $fim = $filtros['fim'] ?? null;

        $fimReferencia = $fim ? Carbon::parse($fim) : now();
        $inicioReferencia = $inicio
            ? Carbon::parse($inicio)
            : $fimReferencia->copy()->startOfMonth()->subMonths(self::MESES_PADRAO - 1);

        $mesInicial = $inicioReferencia->copy()->startOfMonth();
        $mesFinal = $fimReferencia->copy()->endOfMonth();
        $totalMeses = (int) round(abs($mesInicial->diffInMonths($mesFinal->copy()->startOfMonth()))) + 1;
        $agrupamento = $totalMeses > self::LIMITE_MENSAL ? 'ano' : 'mes';

        // Mantém todas as categorias do período, inclusive sem trocas.
        $meses = [];
        $cursor = $mesInicial->copy();
        while ($cursor->lte($mesFinal)) {
            $chave = $agrupamento === 'ano' ? $cursor->format('Y') : $cursor->format('Y-m');
            $meses[$chave] ??= [
                'chave' => $chave,
                'rotulo' => $agrupamento === 'ano' ? $cursor->format('Y') : $cursor->format('m/Y'),
                'rodeiro' => 0,
                'motor' => 0,
            ];
            $cursor->addMonth();
        }

        $motivos = ['rodeiro' => [], 'motor' => []];
        $frotas = [];
        $totais = ['rodeiro' => 0, 'motor' => 0];
        $tipos = !empty($filtros['tipo']) ? [$filtros['tipo']] : ['rodeiro', 'motor'];
        $tamanho = $agrupamento === 'ano' ? 4 : 7;

        // Sem datas, todas as seções (cards, motivos e frotas) usam a mesma
        // janela padrão do gráfico: os últimos seis meses.
        $filtrosEfetivos = $filtros;
        if ($inicio === null && $fim === null) {
            $filtrosEfetivos['inicio'] = $mesInicial->toDateString();
        }

        foreach ($tipos as $tipo) {
            $consulta = $this->base($tipo, $filtrosEfetivos);

            $totais[$tipo] = (clone $consulta)->count();

            $porPeriodo = (clone $consulta)
                ->whereBetween('i.data_retirada', [
                    $mesInicial->toDateString(), $mesFinal->toDateString(),
                ])
                ->selectRaw("SUBSTR(i.data_retirada,1,{$tamanho}) as mes, COUNT(*) as total")
                ->groupByRaw("SUBSTR(i.data_retirada,1,{$tamanho})")
                ->get();

            foreach ($porPeriodo as $registro) {
                if (isset($meses[$registro->mes])) {
                    $meses[$registro->mes][$tipo] = (int) $registro->total;
                }
            }

            $porMotivo = (clone $consulta)
                ->leftJoin('motivos_retirada as m', 'm.id', '=', 'i.motivo_retirada_id')
                ->selectRaw("COALESCE(m.descricao, 'Não informado') as motivo, COUNT(*) as total")
                ->groupByRaw("COALESCE(m.descricao, 'Não informado')")
                ->get();

            foreach ($porMotivo as $linha) {
                $motivos[$tipo][$linha->motivo] = (int) $linha->total;
            }

            // Comparativo restrito às frotas operacionais (exclui frotas de teste).
            $porFrota = (clone $consulta)->whereIn('f.codigo', ['I', 'J', 'L'])->select('f.codigo as frota')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('f.codigo')->get();

            foreach ($porFrota as $linha) {
                $frotas[$linha->frota] ??= ['rodeiro' => 0, 'motor' => 0];
                $frotas[$linha->frota][$tipo] += (int) $linha->total;
            }
        }

        arsort($motivos['rodeiro']);
        arsort($motivos['motor']);
        ksort($frotas);

        return [
            'meses' => array_values($meses),
            'agrupamento' => $agrupamento,
            'motivos' => $motivos,
            'frotas' => $frotas,
            'totais' => $totais,
            'total' => array_sum($totais),
            'periodo_grafico' => [$mesInicial->toDateString(), $mesFinal->toDateString()],
            'periodo_filtrado' => $inicio !== null || $fim !== null,
            'tipos' => $tipos,
        ];
    }

    /** Filtra somente retiradas efetivadas, respeitando o catálogo de motivos. */
    private function base(string $tipo, array $filtros)
    {
        $tabela = $tipo === 'rodeiro' ? 'instalacoes_rodeiros' : 'instalacoes_motores';

        return DB::table($tabela . ' as i')
            ->join('eixos as e', 'e.id', '=', 'i.eixo_id')
            ->join('carros as c', 'c.id', '=', 'e.carro_id')
            ->join('trens as t', 't.id', '=', 'c.trem_id')
            ->join('frotas as f', 'f.id', '=', 't.frota_id')
            ->whereNotNull('i.data_retirada')
            ->when($filtros['inicio'] ?? null, fn ($q, $v) => $q->whereDate('i.data_retirada', '>=', $v))
            ->when($filtros['fim'] ?? null, fn ($q, $v) => $q->whereDate('i.data_retirada', '<=', $v))
            ->when($filtros['frota'] ?? null, fn ($q, $v) => $q->where('f.codigo', $v))
            ->when($filtros['trem'] ?? null, fn ($q, $v) => $q->where('t.codigo', $v))
            ->when($filtros['carro'] ?? null, fn ($q, $v) => $q->where('c.codigo', $v))
            ->when($filtros['motivo_id'] ?? null, fn ($q, $v) => $q->where('i.motivo_retirada_id', $v));
    }
}
