<?php

namespace App\Http\Controllers;

use App\Models\Eixo;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\Motor;
use App\Models\MotivoRetirada;
use App\Models\PendenciaEquipamento;
use App\Models\Rodeiro;
use App\Services\SubstituicaoEquipamentoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Apresenta a tela de substituição e recebe a confirmação da troca.
 * A lógica transacional fica concentrada no serviço de domínio.
 */
class MovimentacaoEquipamentoController extends Controller
{
    public function create(Request $request, Eixo $eixo, string $tipo): View
    {
        abort_unless(in_array($tipo, ['rodeiro', 'motor'], true), 404);

        // Carrega a hierarquia somente para identificar claramente a posição.
        $eixo->load('carro.trem.frota');
        $instalacao = $this->instalacaoAtual($eixo, $tipo);

        // Preenche o motivo somente quando ele pertence a uma pendência
        // aberta da série que está instalada nesta mesma posição.
        // Se houver várias, prevalece a de maior criticidade; em empate,
        // a ocorrência mais recente. Motivos inativos não são sugeridos.
        $equipamentoAtual = $instalacao?->{$tipo};
        $motivos = MotivoRetirada::where('tipo_equipamento', $tipo)
            ->where('ativo', true)->orderBy('descricao')->get();

        $motivoSugeridoId = null;
        if ($equipamentoAtual) {
            $chaveEquipamento = $tipo === 'rodeiro' ? 'rodeiro_id' : 'motor_id';

            $pendenciaPrioritaria = PendenciaEquipamento::query()
                ->where('eixo_id', $eixo->id)
                ->where($chaveEquipamento, $equipamentoAtual->id)
                ->where('situacao', 'aberta')
                ->whereNotNull('motivo_retirada_id')
                ->whereIn('motivo_retirada_id', $motivos->pluck('id'))
                ->orderByRaw("CASE prioridade WHEN 'critica' THEN 1 WHEN 'alta' THEN 2 WHEN 'media' THEN 3 WHEN 'baixa' THEN 4 ELSE 5 END")
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();

            $motivoSugeridoId = $pendenciaPrioritaria?->motivo_retirada_id;
        }

        return view('equipamentos.movimentar', [
            'eixo' => $eixo,
            'tipo' => $tipo,
            // Permite retornar à lista de pendências após realizar a troca.
            'origemPendencias' => $request->query('origem') === 'pendencias',
            'atual' => $equipamentoAtual,
            'motivoSugeridoId' => $motivoSugeridoId,
            'dataInstalacao' => $instalacao?->data_instalacao?->format('Y-m-d'),
            // A lista contém somente itens do tipo solicitado com status em estoque.
            // A validação definitiva ocorre no serviço, durante a substituição.
            'equipamentosEstoque' => ($tipo === 'rodeiro' ? Rodeiro::query() : Motor::query())
                ->where('status', 'estoque')
                ->orderBy('numero_serie')
                ->pluck('numero_serie'),
            // Apenas motivos ativos do tipo de equipamento escolhido.
            'motivos' => $motivos,
        ]);
    }

    public function store(
        Request $request,
        Eixo $eixo,
        string $tipo,
        SubstituicaoEquipamentoService $service
    ): RedirectResponse {
        abort_unless(in_array($tipo, ['rodeiro', 'motor'], true), 404);

        // Validação de formato; regras de estoque e instalação são verificadas
        // novamente no serviço dentro da transação.
        $dados = $request->validate([
            'numero_serie_saida' => ['required', 'string', 'max:50'],
            // Permite escolher a série na lista ou digitá-la manualmente.
            // O campo manual prevalece se ambos estiverem preenchidos.
            'numero_serie_entrada' => ['nullable', 'string', 'max:50', 'required_without:numero_serie_estoque'],
            'numero_serie_estoque' => ['nullable', 'string', 'max:50', 'required_without:numero_serie_entrada'],
            'data_movimentacao' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'motivo_retirada_id' => ['required', 'integer', 'exists:motivos_retirada,id'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
            'origem' => ['nullable', 'in:pendencias'],
        ]);

        // Quando o usuário digita uma série, ela tem prioridade sobre a seleção.
        // trim() evita divergências ocasionadas por espaços antes/depois da série.
        $serieEntrada = trim($dados['numero_serie_entrada'] ?? '');
        if ($serieEntrada === '') {
            $serieEntrada = trim($dados['numero_serie_estoque'] ?? '');
        }

        $service->substituir(
            $eixo,
            $tipo,
            $serieEntrada,
            $dados['numero_serie_saida'],
            $dados['data_movimentacao'],
            (int) $dados['motivo_retirada_id'],
            $dados['observacoes'] ?? null
        );

        // Se a troca começou pela lista de pendências, retorna à listagem
        // para que o usuário veja imediatamente a pendência resolvida.
        if (($dados['origem'] ?? null) === 'pendencias') {
            return redirect()->route('pendencias.index')
                ->with('success', 'Substituição registrada; pendências vinculadas ao equipamento foram encerradas.');
        }

        return redirect()->route('equipamentos.hierarquica', [
            'frota_id' => $eixo->carro->trem->frota_id,
            'trem_id' => $eixo->carro->trem_id,
            'carro_id' => $eixo->carro_id,
        ])->with('success', 'Substituição registrada com sucesso.');
    }

    /** Formulário de primeira instalação em eixo sem equipamento do tipo. */
    public function instalarForm(Eixo $eixo, string $tipo): View
    {
        abort_unless(in_array($tipo, ['rodeiro', 'motor'], true), 404);

        $eixo->load('carro.trem.frota');

        return view('equipamentos.instalar', [
            'eixo' => $eixo,
            'tipo' => $tipo,
            'atual' => $this->instalacaoAtual($eixo, $tipo)?->{$tipo},
            'equipamentosEstoque' => ($tipo === 'rodeiro' ? Rodeiro::query() : Motor::query())
                ->where('status', 'estoque')
                ->orderBy('numero_serie')
                ->pluck('numero_serie'),
        ]);
    }

    public function instalar(
        Request $request,
        Eixo $eixo,
        string $tipo,
        SubstituicaoEquipamentoService $service
    ): RedirectResponse {
        abort_unless(in_array($tipo, ['rodeiro', 'motor'], true), 404);

        $dados = $request->validate([
            'numero_serie_entrada' => ['nullable', 'string', 'max:50', 'required_without:numero_serie_estoque'],
            'numero_serie_estoque' => ['nullable', 'string', 'max:50', 'required_without:numero_serie_entrada'],
            'data_instalacao' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ]);

        // Mesma regra da substituição: a série digitada prevalece sobre a lista.
        $serie = trim($dados['numero_serie_entrada'] ?? '');
        if ($serie === '') {
            $serie = trim($dados['numero_serie_estoque'] ?? '');
        }

        $service->instalar($eixo, $tipo, $serie, $dados['data_instalacao'], $dados['observacoes'] ?? null);

        return redirect()->route('equipamentos.hierarquica', [
            'frota_id' => $eixo->carro->trem->frota_id,
            'trem_id' => $eixo->carro->trem_id,
            'carro_id' => $eixo->carro_id,
        ])->with('success', ucfirst($tipo) . " {$serie} instalado no eixo {$eixo->numero} do carro {$eixo->carro->codigo}.");
    }

    private function instalacaoAtual(Eixo $eixo, string $tipo): InstalacaoRodeiro|InstalacaoMotor|null
    {
        // Somente a instalação sem data de retirada representa o equipamento atual.
        if ($tipo === 'rodeiro') {
            return InstalacaoRodeiro::where('eixo_id', $eixo->id)
                ->whereNull('data_retirada')->with('rodeiro')->first();
        }

        return InstalacaoMotor::where('eixo_id', $eixo->id)
            ->whereNull('data_retirada')->with('motor')->first();
    }

    public function historico(Eixo $eixo): View
    {
        // Exibe entradas e saídas, inclusive a instalação que ainda está ativa.
        $eixo->load('carro.trem.frota');
        $rodeiros = InstalacaoRodeiro::where('eixo_id', $eixo->id)
            ->with('rodeiro')->orderByDesc('data_instalacao')->orderByDesc('id')->get();
        $motores = InstalacaoMotor::where('eixo_id', $eixo->id)
            ->with('motor')->orderByDesc('data_instalacao')->orderByDesc('id')->get();

        return view('equipamentos.historico', compact('eixo', 'rodeiros', 'motores'));
    }
}
