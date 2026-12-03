<?php

namespace App\Http\Controllers;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\PendenciaEquipamento;
use App\Models\Frota;
use App\Models\Trem;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Consulta hierárquica, somente leitura, da estrutura ferroviária.
 *
 * Navegação: frota -> trem -> carro -> eixos -> equipamentos instalados.
 * As relações com instalação filtram data_retirada nula para mostrar apenas
 * equipamentos atualmente associados ao eixo.
 */
class ConsultaHierarquicaController extends Controller
{
    public function index(Request $request): View
    {
        // Todos os identificadores dos filtros devem existir no banco.
        $filtros = $request->validate([
            'frota_id' => ['nullable', 'integer', 'exists:frotas,id'],
            'trem_id' => ['nullable', 'integer', 'exists:trens,id'],
            'carro_id' => ['nullable', 'integer', 'exists:carros,id'],
        ]);

        $frotaId = $filtros['frota_id'] ?? null;
        $tremId = $filtros['trem_id'] ?? null;
        $carroId = $filtros['carro_id'] ?? null;

        // Filtros dependentes não podem ser utilizados sem seus respectivos pais.
        if (($tremId && !$frotaId) || ($carroId && !$tremId)) {
            abort(404, 'Seleção hierárquica incompleta.');
        }

        // A listagem inicial consulta apenas frotas; não carrega milhares de eixos.
        $frotas = Frota::orderBy('codigo')->get();
        $trens = $frotaId
            ? Trem::where('frota_id', $frotaId)->orderBy('codigo')->get()
            : collect();
        $carros = collect();
        $eixos = collect();
        $pendenciasPorEixo = collect();

        $frotaSelecionada = $frotaId ? $frotas->firstWhere('id', $frotaId) : null;
        $tremSelecionado = null;
        $carroSelecionado = null;

        if ($tremId) {
            // Procurar dentro dos trens da frota selecionada impede combinações
            // inconsistentes, por exemplo frota I com um trem da frota J.
            $tremSelecionado = $trens->firstWhere('id', $tremId);

            if (!$tremSelecionado) {
                abort(404, 'Este trem não pertence à frota selecionada.');
            }

            $carros = Carro::where('trem_id', $tremId)->orderBy('posicao')->get();
        }

        if ($carroId) {
            $carroSelecionado = $carros->firstWhere('id', $carroId);
            if (!$carroSelecionado) {
                abort(404, 'Este carro não pertence ao trem selecionado.');
            }
        }

        if ($tremSelecionado) {
            // Selecionar apenas o trem exibe todos os seus carros e eixos.
            // O filtro de carro permanece opcional para detalhar uma composição.
            $eixos = Eixo::query()
                ->whereHas('carro', fn ($q) => $q->where('trem_id', $tremSelecionado->id))
                ->when($carroSelecionado, fn ($q) => $q->where('carro_id', $carroSelecionado->id))
                ->with([
                    'carro',
                    'instalacoesRodeiros' => fn ($q) => $q
                        ->whereNull('data_retirada')->with('rodeiro'),
                    'instalacoesMotores' => fn ($q) => $q
                        ->whereNull('data_retirada')->with('motor'),
                ])
                ->get()
                ->sortBy(fn ($eixo) => sprintf('%04d-%04d', $eixo->carro->posicao, $eixo->numero))
                ->values();

            // Uma consulta agregada recupera apenas pendências abertas nos
            // eixos selecionados; a view associa a pendência à série que
            // continua instalada, excluindo ocorrências de peças retiradas.
            if ($eixos->isNotEmpty()) {
                $rodeirosAtivos = $eixos->flatMap(
                    fn ($e) => $e->instalacoesRodeiros->pluck('rodeiro_id')
                )->filter()->unique()->values()->all();

                $motoresAtivos = $eixos->flatMap(
                    fn ($e) => $e->instalacoesMotores->pluck('motor_id')
                )->filter()->unique()->values()->all();

                $pendenciasPorEixo = PendenciaEquipamento::query()
                    ->whereIn('eixo_id', $eixos->pluck('id'))
                    ->where('situacao', 'aberta')
                    ->where(function ($q) use ($rodeirosAtivos, $motoresAtivos) {
                        $q->whereIn('rodeiro_id', $rodeirosAtivos)
                            ->orWhereIn('motor_id', $motoresAtivos);
                    })
                    ->with('motivoRetirada')
                    ->get()
                    ->groupBy('eixo_id');
            }
        }

        // Setas de navegação: carro anterior/próximo no mesmo trem e trem
        // anterior/próximo na mesma frota (mantendo a posição do carro).
        $navegacao = ['carroAnterior' => null, 'carroProximo' => null, 'tremAnterior' => null, 'tremProximo' => null];

        if ($carroSelecionado) {
            $indiceCarro = $carros->search(fn ($c) => $c->id === $carroSelecionado->id);
            $navegacao['carroAnterior'] = $indiceCarro > 0 ? $carros->get($indiceCarro - 1) : null;
            $navegacao['carroProximo'] = $carros->get($indiceCarro + 1);
        }

        if ($tremSelecionado) {
            $indiceTrem = $trens->search(fn ($t) => $t->id === $tremSelecionado->id);
            foreach (['tremAnterior' => $indiceTrem - 1, 'tremProximo' => $indiceTrem + 1] as $chave => $indice) {
                $trem = $indice >= 0 ? $trens->get($indice) : null;
                if ($trem) {
                    $carroMesmaPosicao = $carroSelecionado
                        ? Carro::where('trem_id', $trem->id)->where('posicao', $carroSelecionado->posicao)->first()
                        : null;
                    $navegacao[$chave] = ['trem' => $trem, 'carro' => $carroMesmaPosicao];
                }
            }
        }
        return view('equipamentos.hierarquica', compact(
            'frotas', 'trens', 'carros', 'eixos',
            'frotaSelecionada', 'tremSelecionado', 'carroSelecionado',
            'frotaId', 'tremId', 'carroId', 'navegacao', 'pendenciasPorEixo'
        ));
    }
}
