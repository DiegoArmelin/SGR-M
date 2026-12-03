<?php

namespace App\Http\Controllers;

use App\Models\Frota;
use App\Models\MotivoRetirada;
use App\Models\Trem;
use App\Services\HistoricoSubstituicoesService;
use App\Services\DashboardGerencialService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Indicadores consolidados somente leitura para os três perfis do projeto. */
class DashboardGerencialController extends Controller
{
    /** Regras comuns de localização e período das duas abas. */
    private function regrasComuns(): array
    {
        return [
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'frota' => ['nullable', 'string', Rule::exists('frotas', 'codigo')],
            'trem' => ['nullable', 'string', Rule::exists('trens', 'codigo')],
            'carro' => ['nullable', 'string', Rule::exists('carros', 'codigo')],
            'tipo' => ['nullable', Rule::in(['rodeiro', 'motor'])],
        ];
    }

    /** Validação comum aos filtros dos gráficos e do PDF imprimível. */
    private function filtrosHistorico(Request $request): array
    {
        $filtros = $request->validate($this->regrasComuns() + [
            'motivo_id' => ['nullable', 'integer', Rule::exists('motivos_retirada', 'id')],
        ]);

        return $this->conferirLocalizacao($filtros);
    }

    /** Rejeita combinações inconsistentes (ex.: trem de outra frota). */
    private function conferirLocalizacao(array $filtros): array
    {
        if (!empty($filtros['trem'])) {
            $trem = Trem::with('frota')->where('codigo', $filtros['trem'])->first();
            if (!empty($filtros['frota']) && $trem?->frota?->codigo !== $filtros['frota']) {
                throw ValidationException::withMessages(['trem' => 'O trem selecionado não pertence à frota informada.']);
            }
            if (!empty($filtros['carro']) && !$trem?->carros()->where('codigo', $filtros['carro'])->exists()) {
                throw ValidationException::withMessages(['carro' => 'O carro selecionado não pertence ao trem informado.']);
            }
        }

        return $filtros;
    }

    /** Trens com carros para os seletores em cascata. */
    private function trens(): Collection
    {
        return Trem::with(['frota', 'carros' => fn ($q) => $q->orderBy('posicao')])->orderBy('codigo')->get();
    }

    public function index(Request $request, DashboardGerencialService $dashboard): View
    {
        $filtros = $this->conferirLocalizacao($request->validate($this->regrasComuns()));

        return view('dashboard-gerencial.index', [
            'dados' => $dashboard->consultar($filtros),
            'filtros' => $filtros,
            'frotas' => Frota::orderBy('codigo')->get(),
            'trens' => $this->trens(),
        ]);
    }

    /** Aba histórica: gráficos e filtros utilizam sempre a mesma agregação. */
    public function historico(Request $request, HistoricoSubstituicoesService $historico): View
    {
        $filtros = $this->filtrosHistorico($request);

        return view('dashboard-gerencial.historico', [
            'dados' => $historico->consultar($filtros),
            'filtros' => $filtros,
            'frotas' => Frota::orderBy('codigo')->get(),
            'trens' => $this->trens(),
            'motivosCatalogo' => MotivoRetirada::orderBy('tipo_equipamento')->orderBy('descricao')->get(),
        ]);
    }

    /** Página preparada para Imprimir > Salvar como PDF pelo navegador. */
    public function imprimirHistorico(Request $request, HistoricoSubstituicoesService $historico): View
    {
        $filtros = $this->filtrosHistorico($request);

        return view('dashboard-gerencial.historico-pdf', [
            'dados' => $historico->consultar($filtros),
            'filtros' => $filtros,
            'motivo' => isset($filtros['motivo_id'])
                ? MotivoRetirada::find($filtros['motivo_id'])?->descricao : null,
        ]);
    }
}
