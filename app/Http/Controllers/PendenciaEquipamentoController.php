<?php

namespace App\Http\Controllers;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\Motor;
use App\Models\MotivoRetirada;
use App\Models\Trem;
use App\Models\PendenciaEquipamento;
use App\Models\Rodeiro;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Gerencia pendências técnicas, preservando o vínculo com o equipamento.
 * Todos os perfis autenticados podem registrar e consultar pendências.
 */
class PendenciaEquipamentoController extends Controller
{
    /** Lista pendências com filtros, ordenando abertas e mais prioritárias primeiro. */
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'situacao' => ['nullable', Rule::in(['aberta', 'resolvida'])],
            'tipo' => ['nullable', Rule::in(['rodeiro', 'motor'])],
            'prioridade' => ['nullable', Rule::in(['critica', 'alta', 'media', 'baixa'])],
            'frota' => ['nullable', 'string', Rule::exists('frotas', 'codigo')],
            'trem' => ['nullable', 'string', Rule::exists('trens', 'codigo')],
            'carro' => ['nullable', 'string', Rule::exists('carros', 'codigo')],
            'motivo_id' => ['nullable', 'integer', Rule::exists('motivos_retirada', 'id')],
            'serie' => ['nullable', 'string', 'max:50'],
            'registrado_por' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'inicio' => ['nullable', 'date_format:Y-m-d'],
            'fim' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:inicio'],
            'por_pagina' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])],
        ]);

        $serie = trim($filtros['serie'] ?? '');

        $pendencias = PendenciaEquipamento::query()
            ->with(['rodeiro', 'motor', 'motivoRetirada', 'autor', 'eixo.carro.trem.frota',
                // Carrega o vínculo atual apenas para habilitar a ação de troca
                // quando a pendência ainda se refere ao item instalado.
                'eixo.instalacoesRodeiros' => fn ($q) => $q->whereNull('data_retirada'),
                'eixo.instalacoesMotores' => fn ($q) => $q->whereNull('data_retirada')])
            ->when($filtros['situacao'] ?? null, fn ($q, $v) => $q->where('situacao', $v))
            ->when(($filtros['tipo'] ?? '') === 'rodeiro', fn ($q) => $q->whereNotNull('rodeiro_id'))
            ->when(($filtros['tipo'] ?? '') === 'motor', fn ($q) => $q->whereNotNull('motor_id'))
            ->when($filtros['prioridade'] ?? null, fn ($q, $v) => $q->where('prioridade', $v))
            ->when($filtros['motivo_id'] ?? null, fn ($q, $v) => $q->where('motivo_retirada_id', $v))
            ->when($filtros['registrado_por'] ?? null, fn ($q, $v) => $q->where('registrado_por', $v))
            // Localização pela posição em que a pendência foi registrada.
            ->when($filtros['frota'] ?? null, fn ($q, $v) => $q->whereHas('eixo.carro.trem.frota', fn ($f) => $f->where('codigo', $v)))
            ->when($filtros['trem'] ?? null, fn ($q, $v) => $q->whereHas('eixo.carro.trem', fn ($t) => $t->where('codigo', $v)))
            ->when($filtros['carro'] ?? null, fn ($q, $v) => $q->whereHas('eixo.carro', fn ($c) => $c->where('codigo', $v)))
            ->when($serie !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('rodeiro', fn ($r) => $r->where('numero_serie', 'like', '%' . $serie . '%'))
                ->orWhereHas('motor', fn ($m) => $m->where('numero_serie', 'like', '%' . $serie . '%'))))
            ->when($filtros['inicio'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filtros['fim'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->orderByRaw("CASE situacao WHEN 'aberta' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE prioridade WHEN 'critica' THEN 1 WHEN 'alta' THEN 2 WHEN 'media' THEN 3 ELSE 4 END")
            ->orderByDesc('created_at')
            ->paginate((int) ($filtros['por_pagina'] ?? 20))->withQueryString();

        return view('pendencias.index', [
            'pendencias' => $pendencias,
            'filtros' => $filtros,
            'frotas' => Frota::orderBy('codigo')->get(),
            'trens' => Trem::with(['frota', 'carros' => fn ($q) => $q->orderBy('posicao')])->orderBy('codigo')->get(),
            'motivos' => MotivoRetirada::orderBy('tipo_equipamento')->orderBy('descricao')->get(),
            'autores' => User::whereIn('id', PendenciaEquipamento::query()->select('registrado_por')->distinct())
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Exibe seletores progressivos de frota, trem, carro e eixo.
     *
     * O formulário GET muda apenas os filtros; nenhum equipamento é alterado.
     * As opções são sempre conferidas contra seus pais para evitar combinações
     * inválidas de IDs (ex.: carro da frota J no trem I01).
     */
    public function create(Request $request): View
    {
        $filtros = $request->validate([
            'frota_id' => ['nullable', 'integer', 'exists:frotas,id'],
            'trem_id' => ['nullable', 'integer', 'exists:trens,id'],
            'carro_id' => ['nullable', 'integer', 'exists:carros,id'],
            'eixo_id' => ['nullable', 'integer', 'exists:eixos,id'],
            'tipo' => ['nullable', Rule::in(['rodeiro', 'motor'])],
        ]);

        $frotaId = $filtros['frota_id'] ?? null;
        $tremId = $filtros['trem_id'] ?? null;
        $carroId = $filtros['carro_id'] ?? null;
        $eixoId = $filtros['eixo_id'] ?? null;
        $tipo = $filtros['tipo'] ?? 'rodeiro';

        if (($tremId && !$frotaId) || ($carroId && !$tremId)
            || ($eixoId && !$carroId)) {
            abort(404, 'Seleção hierárquica incompleta.');
        }

        $frotas = Frota::orderBy('codigo')->get();
        $trens = $frotaId
            ? Trem::where('frota_id', $frotaId)->orderBy('codigo')->get()
            : collect();
        $carros = collect();
        $eixos = collect();
        $eixoSelecionado = null;
        $equipamentoInstalado = null;
        $pendenciasExistentes = collect();
        $dataInstalacaoEquipamento = null;

        if ($tremId) {
            abort_unless($trens->contains('id', $tremId), 404);
            $carros = Carro::where('trem_id', $tremId)->orderBy('posicao')->get();
        }

        if ($carroId) {
            abort_unless($carros->contains('id', $carroId), 404);
            $eixos = Eixo::where('carro_id', $carroId)->orderBy('numero')->get();
        }

        if ($eixoId) {
            $eixoSelecionado = $eixos->firstWhere('id', $eixoId);
            abort_unless($eixoSelecionado, 404);

            // Consulta apenas a instalação atual, sem incluir equipamento retirado.
            $instalacaoModel = $tipo === 'rodeiro'
                ? InstalacaoRodeiro::class : InstalacaoMotor::class;
            $relacao = $tipo === 'rodeiro' ? 'rodeiro' : 'motor';

            $instalacao = $instalacaoModel::where('eixo_id', $eixoId)
                ->whereNull('data_retirada')->with($relacao)->first();
            $equipamentoInstalado = $instalacao?->{$relacao};
            $dataInstalacaoEquipamento = $instalacao?->data_instalacao;

            // Exibe somente ocorrências abertas do equipamento atualmente
            // instalado na posição e do tipo selecionado. Históricos de peças
            // retiradas ou pendências de outro tipo não aparecem neste quadro.
            if ($equipamentoInstalado) {
                $chave = $tipo === 'rodeiro' ? 'rodeiro_id' : 'motor_id';

                $pendenciasExistentes = PendenciaEquipamento::query()
                    ->where('eixo_id', $eixoSelecionado->id)
                    ->where($chave, $equipamentoInstalado->id)
                    ->where('situacao', 'aberta')
                    ->with('motivoRetirada')
                    ->orderByRaw("CASE prioridade WHEN 'critica' THEN 1 WHEN 'alta' THEN 2 WHEN 'media' THEN 3 WHEN 'baixa' THEN 4 ELSE 5 END")
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get();
            }
        }

        // Reutiliza o catálogo de defeitos e motivos, limitado ao tipo e a ativos.
        $motivos = MotivoRetirada::query()
            ->where('tipo_equipamento', $tipo)
            ->where('ativo', true)
            ->orderBy('descricao')
            ->get();

        return view('pendencias.create', compact(
            'frotas', 'trens', 'carros', 'eixos', 'eixoSelecionado',
            'equipamentoInstalado', 'frotaId', 'tremId', 'carroId', 'eixoId', 'tipo',
            'motivos', 'pendenciasExistentes', 'dataInstalacaoEquipamento'
        ));
    }

    /**
     * Identifica o equipamento pela posição escolhida no momento da gravação.
     *
     * IDs de frota, trem e carro são revalidados no servidor, não apenas na view.
     * A pendência registra tanto a posição de origem quanto o equipamento atual,
     * mantendo a rastreabilidade se o item for substituído futuramente.
     */
    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'frota_id' => ['required', 'integer', 'exists:frotas,id'],
            'trem_id' => ['required', 'integer', 'exists:trens,id'],
            'carro_id' => ['required', 'integer', 'exists:carros,id'],
            'eixo_id' => ['required', 'integer', 'exists:eixos,id'],
            'tipo' => ['required', Rule::in(['rodeiro', 'motor'])],
            'motivo_retirada_id' => ['required', 'integer', 'exists:motivos_retirada,id'],
            'descricao' => ['nullable', 'string', 'max:500'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
            'prioridade' => ['required', Rule::in(['critica', 'alta', 'media', 'baixa'])],
        ]);

        // O ID precisa pertencer ao catálogo ativo do mesmo tipo de equipamento.
        // Validar novamente no POST evita utilizar opções alteradas manualmente.
        $motivo = MotivoRetirada::query()
            ->whereKey($dados['motivo_retirada_id'])
            ->where('tipo_equipamento', $dados['tipo'])
            ->where('ativo', true)
            ->first();

        if (!$motivo) {
            throw ValidationException::withMessages([
                'motivo_retirada_id' => 'Selecione um motivo ativo do tipo de equipamento correto.',
            ]);
        }

        // Confere pertencimento dos quatro níveis, impedindo associações falsas.
        $eixo = Eixo::query()->whereKey($dados['eixo_id'])
            ->where('carro_id', $dados['carro_id'])
            ->whereHas('carro', fn ($q) => $q
                ->where('trem_id', $dados['trem_id'])
                ->whereHas('trem', fn ($t) => $t->where('frota_id', $dados['frota_id'])))
            ->first();

        if (!$eixo) {
            throw ValidationException::withMessages([
                'eixo_id' => 'A posição selecionada não pertence à frota, trem e carro informados.',
            ]);
        }

        // Lê a instalação sob bloqueio e grava a pendência na mesma transação.
        // Assim, uma movimentação concorrente não deve mudar o vínculo no
        // intervalo entre consulta e criação da pendência.
        DB::transaction(function () use ($dados, $eixo, $request, $motivo): void {
            Eixo::whereKey($eixo->id)->lockForUpdate()->firstOrFail();

            $tipo = $dados['tipo'];
            $model = $tipo === 'rodeiro'
                ? InstalacaoRodeiro::class : InstalacaoMotor::class;
            $fk = $tipo === 'rodeiro' ? 'rodeiro_id' : 'motor_id';

            $instalacao = $model::where('eixo_id', $eixo->id)
                ->whereNull('data_retirada')->lockForUpdate()->first();

            if (!$instalacao) {
                throw ValidationException::withMessages([
                    'eixo_id' => 'Não há equipamento deste tipo instalado nesta posição.',
                ]);
            }

            PendenciaEquipamento::create([
                'eixo_id' => $eixo->id,
                'rodeiro_id' => $tipo === 'rodeiro' ? $instalacao->{$fk} : null,
                'motor_id' => $tipo === 'motor' ? $instalacao->{$fk} : null,
                // O texto de descrição é mantido para compatibilidade com as
                // pendências antigas; novas ocorrências usam o motivo do catálogo.
                'motivo_retirada_id' => $motivo->id,
                'descricao' => $motivo->descricao,
                'observacoes' => $dados['observacoes'] ?? null,
                'prioridade' => $dados['prioridade'],
                'situacao' => 'aberta',
                'registrado_por' => $request->user()->id,
            ]);
        }, 3);

        return redirect()->route('pendencias.index')
            ->with('success', 'Pendência registrada com sucesso.');
    }

    /**
     * Formulário de edição. A posição e o equipamento são exibidos somente
     * para leitura: alterá-los quebraria a rastreabilidade da ocorrência.
     */
    public function edit(PendenciaEquipamento $pendencia): View|RedirectResponse
    {
        if ($pendencia->situacao !== 'aberta') {
            return redirect()->route('pendencias.index')
                ->withErrors(['pendencia' => 'Somente pendências abertas podem ser editadas.']);
        }

        $pendencia->load(['rodeiro', 'motor', 'motivoRetirada', 'autor', 'eixo.carro.trem.frota']);

        return view('pendencias.edit', [
            'pendencia' => $pendencia,
            'tipo' => $this->tipoPendencia($pendencia),
            'motivos' => $this->motivosEditaveis($pendencia),
        ]);
    }

    /** Atualiza motivo, prioridade e observações de uma pendência aberta. */
    public function update(Request $request, PendenciaEquipamento $pendencia): RedirectResponse
    {
        if ($pendencia->situacao !== 'aberta') {
            return redirect()->route('pendencias.index')
                ->withErrors(['pendencia' => 'Somente pendências abertas podem ser editadas.']);
        }

        $dados = $request->validate([
            'motivo_retirada_id' => ['required', 'integer'],
            'prioridade' => ['required', Rule::in(['critica', 'alta', 'media', 'baixa'])],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ]);

        // Aceita motivos ativos do mesmo tipo ou o motivo já gravado (mesmo que
        // tenha sido desativado depois), sem permitir trocar para outro tipo.
        $motivo = $this->motivosEditaveis($pendencia)->firstWhere('id', (int) $dados['motivo_retirada_id']);
        if (!$motivo) {
            throw ValidationException::withMessages([
                'motivo_retirada_id' => 'Selecione um motivo ativo do tipo de equipamento correto.',
            ]);
        }

        $pendencia->update([
            'motivo_retirada_id' => $motivo->id,
            'descricao' => $motivo->descricao,
            'prioridade' => $dados['prioridade'],
            'observacoes' => $dados['observacoes'] ?? null,
        ]);

        // Volta à listagem com os mesmos filtros, aceitando apenas URLs da própria listagem.
        $retorno = (string) $request->input('retorno', '');
        $destino = str_starts_with($retorno, route('pendencias.index')) ? $retorno : route('pendencias.index');

        return redirect()->to($destino)->with('success', 'Pendência atualizada com sucesso.');
    }

    private function tipoPendencia(PendenciaEquipamento $pendencia): string
    {
        return $pendencia->rodeiro_id !== null ? 'rodeiro' : 'motor';
    }

    private function motivosEditaveis(PendenciaEquipamento $pendencia)
    {
        return MotivoRetirada::query()
            ->where('tipo_equipamento', $this->tipoPendencia($pendencia))
            ->where(fn ($q) => $q->where('ativo', true)
                ->when($pendencia->motivo_retirada_id, fn ($w, $id) => $w->orWhere('id', $id)))
            ->orderBy('descricao')
            ->get();
    }

}
