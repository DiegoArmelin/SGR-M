<?php

namespace App\Http\Controllers;

use App\Models\Frota;
use App\Models\Motor;
use App\Models\Rodeiro;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

// Consulta de equipamentos; a autenticação é aplicada nas rotas.
// O cadastro e a edição ficam no EquipamentoController (somente administrador).
class ConsultaEquipamentosController extends Controller
{
    /** Colunas que podem ser usadas na ordenação da listagem, por tipo. */
    private const ORDENAVEIS = [
        'rodeiro' => ['numero_serie', 'status', 'diametro_lr', 'diametro_lo', 'periodicidade', 'data_atualizacao_condicao'],
        'motor' => ['numero_serie', 'status', 'periodicidade', 'data_atualizacao_condicao'],
    ];

    /** Aplica os filtros e retorna a listagem paginada de rodeiros ou motores. */
    public function index(Request $request): View
    {
        // Restringe o tipo e a situação aos valores esperados pelo domínio.
        $filtros = $request->validate([
            'tipo' => ['nullable', 'in:rodeiro,motor'],
            'numero_serie' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:estoque,instalado,em_manutencao,inativo'],
            'frota' => ['nullable', 'string', Rule::exists('frotas', 'codigo')],
            'condicao' => ['nullable', Rule::in(['periodicidade_vencida', 'diametro_atencao', 'diametro_critico', 'sem_medicao'])],
            'ordenar' => ['nullable', 'string', 'max:40'],
            'direcao' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $tipo = $filtros['tipo'] ?? 'rodeiro';
        $numeroSerie = trim($filtros['numero_serie'] ?? '');
        $status = $filtros['status'] ?? '';
        $frota = $filtros['frota'] ?? '';
        $condicao = $filtros['condicao'] ?? '';
        $ordenar = in_array($filtros['ordenar'] ?? '', self::ORDENAVEIS[$tipo], true)
            ? $filtros['ordenar'] : 'numero_serie';
        $direcao = $filtros['direcao'] ?? 'asc';

        // Seleciona o Model Eloquent adequado sem duplicar a lógica de filtros.
        $query = $tipo === 'motor' ? Motor::query() : Rodeiro::query();

        // Localização atual: somente a instalação ativa do equipamento.
        $query->with(['instalacoes' => fn ($q) => $q->whereNull('data_retirada')
            ->with('eixo.carro.trem.frota')]);

        // Permite pesquisa por parte do número de série.
        if ($numeroSerie !== '') {
            $query->where('numero_serie', 'like', '%' . $numeroSerie . '%');
        }

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($frota !== '') {
            $query->whereHas('instalacoes', fn ($q) => $q->whereNull('data_retirada')
                ->whereHas('eixo.carro.trem.frota', fn ($f) => $f->where('codigo', $frota)));
        }

        $menorDiametro = 'CASE WHEN diametro_lr IS NULL THEN diametro_lo WHEN diametro_lo IS NULL THEN diametro_lr '
            . 'WHEN diametro_lr <= diametro_lo THEN diametro_lr ELSE diametro_lo END';

        match ($condicao) {
            'periodicidade_vencida' => $query->where('periodicidade', '>', 100),
            'diametro_atencao' => $tipo === 'rodeiro' ? $query->whereRaw($menorDiametro . ' < ?', [745]) : null,
            'diametro_critico' => $tipo === 'rodeiro' ? $query->whereRaw($menorDiametro . ' <= ?', [742]) : null,
            'sem_medicao' => $tipo === 'rodeiro'
                ? $query->whereNull('diametro_lr')->whereNull('diametro_lo')->whereNull('periodicidade')
                : $query->whereNull('periodicidade'),
            default => null,
        };

        // Mantém filtros ao mudar de página e limita cada consulta a 20 itens.
        return view('equipamentos.index', [
            'equipamentos' => $query->orderBy($ordenar, $direcao)->orderBy('numero_serie')
                ->paginate(20)->withQueryString(),
            'tipo' => $tipo,
            'numeroSerie' => $numeroSerie,
            'status' => $status,
            'frota' => $frota,
            'condicao' => $condicao,
            'ordenar' => $ordenar,
            'direcao' => $direcao,
            'frotas' => Frota::orderBy('codigo')->get(),
        ]);
    }
}
