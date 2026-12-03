<?php

namespace App\Http\Controllers;

use App\Models\Motor;
use App\Models\Rodeiro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cadastro e atualização de rodeiros e motores (somente administrador).
 *
 * O status "instalado" é controlado exclusivamente pela movimentação de
 * equipamentos: aqui ele não pode ser atribuído nem removido manualmente,
 * evitando divergência entre o status e as instalações ativas.
 */
class EquipamentoController extends Controller
{
    /** Status que podem ser escolhidos manualmente no formulário. */
    public const STATUS_EDITAVEIS = [
        'estoque' => 'Em estoque',
        'em_manutencao' => 'Em manutenção',
        'inativo' => 'Inativo',
    ];

    public function create(Request $request): View
    {
        $tipo = $request->query('tipo') === 'motor' ? 'motor' : 'rodeiro';

        return view('equipamentos.form', [
            'tipo' => $tipo,
            'equipamento' => $this->novoModel($tipo),
            'instalado' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tipo = $request->input('tipo') === 'motor' ? 'motor' : 'rodeiro';
        $dados = $this->validar($request, $tipo);

        $equipamento = $this->novoModel($tipo);
        $equipamento->fill($this->normalizar($dados, $tipo, null));
        $equipamento->save();

        return redirect()
            ->route('equipamentos.index', ['tipo' => $tipo, 'numero_serie' => $equipamento->numero_serie])
            ->with('success', ($tipo === 'rodeiro' ? 'Rodeiro' : 'Motor') . ' cadastrado com sucesso.');
    }

    public function edit(string $tipo, int $id): View
    {
        $equipamento = $this->buscar($tipo, $id);

        return view('equipamentos.form', [
            'tipo' => $tipo,
            'equipamento' => $equipamento,
            'instalado' => $this->possuiInstalacaoAtiva($equipamento),
        ]);
    }

    public function update(Request $request, string $tipo, int $id): RedirectResponse
    {
        $equipamento = $this->buscar($tipo, $id);
        $dados = $this->validar($request, $tipo, $equipamento);

        $equipamento->fill($this->normalizar($dados, $tipo, $equipamento));
        $equipamento->save();

        return redirect()
            ->route('equipamentos.index', ['tipo' => $tipo, 'numero_serie' => $equipamento->numero_serie])
            ->with('success', ($tipo === 'rodeiro' ? 'Rodeiro' : 'Motor') . ' atualizado com sucesso.');
    }

    private function novoModel(string $tipo): Model
    {
        return $tipo === 'motor' ? new Motor(['status' => 'estoque']) : new Rodeiro(['status' => 'estoque']);
    }

    private function buscar(string $tipo, int $id): Model
    {
        abort_unless(in_array($tipo, ['rodeiro', 'motor'], true), 404);

        return $tipo === 'motor' ? Motor::findOrFail($id) : Rodeiro::findOrFail($id);
    }

    private function possuiInstalacaoAtiva(Model $equipamento): bool
    {
        return $equipamento->exists
            && $equipamento->instalacoes()->whereNull('data_retirada')->exists();
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, string $tipo, ?Model $equipamento = null): array
    {
        $tabela = $tipo === 'motor' ? 'motores' : 'rodeiros';
        $instalado = $equipamento && $this->possuiInstalacaoAtiva($equipamento);

        // Normaliza antes de validar: a unicidade não depende de maiúsculas/minúsculas.
        if (is_string($request->input('numero_serie'))) {
            $request->merge(['numero_serie' => mb_strtoupper(trim($request->input('numero_serie')))]);
        }

        $regras = [
            'numero_serie' => [
                'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._\-\/]+$/',
                Rule::unique($tabela, 'numero_serie')->ignore($equipamento?->id),
            ],
            // Equipamento instalado mantém o status; os demais escolhem entre os editáveis.
            'status' => $instalado
                ? ['nullable']
                : ['required', Rule::in(array_keys(self::STATUS_EDITAVEIS))],
            'periodicidade' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'data_atualizacao_condicao' => ['nullable', 'date', 'before_or_equal:now'],
            'observacoes' => ['nullable', 'string', 'max:2000'],
        ];

        if ($tipo === 'rodeiro') {
            $regras['diametro_lr'] = ['nullable', 'numeric', 'min:0', 'max:9999.99'];
            $regras['diametro_lo'] = ['nullable', 'numeric', 'min:0', 'max:9999.99'];
        }

        return $request->validate($regras, [
            'numero_serie.regex' => 'O número de série aceita apenas letras, números, ponto, hífen, barra e sublinhado.',
        ], [
            'numero_serie' => 'número de série',
            'diametro_lr' => 'diâmetro LR',
            'diametro_lo' => 'diâmetro LO',
            'data_atualizacao_condicao' => 'data da condição',
        ]);
    }

    /**
     * Prepara os atributos para gravação. Quando uma medição muda e a data
     * da condição não foi informada, registra o momento da alteração.
     *
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function normalizar(array $dados, string $tipo, ?Model $equipamento): array
    {
        $atributos = [
            'numero_serie' => mb_strtoupper(trim($dados['numero_serie'])),
            'periodicidade' => $dados['periodicidade'] ?? null,
            'observacoes' => $dados['observacoes'] ?? null,
        ];

        if ($tipo === 'rodeiro') {
            $atributos['diametro_lr'] = $dados['diametro_lr'] ?? null;
            $atributos['diametro_lo'] = $dados['diametro_lo'] ?? null;
        }

        if (!$equipamento || !$this->possuiInstalacaoAtiva($equipamento)) {
            $atributos['status'] = $dados['status'];
        }

        $campos = $tipo === 'rodeiro' ? ['diametro_lr', 'diametro_lo', 'periodicidade'] : ['periodicidade'];
        $mudouCondicao = collect($campos)->contains(function ($campo) use ($atributos, $equipamento) {
            $anterior = $equipamento?->{$campo};
            $novo = $atributos[$campo];

            return ($anterior === null ? null : (float) $anterior) !== ($novo === null ? null : (float) $novo);
        });

        if (!empty($dados['data_atualizacao_condicao'])) {
            $atributos['data_atualizacao_condicao'] = $dados['data_atualizacao_condicao'];
        } elseif ($mudouCondicao && collect($campos)->contains(fn ($c) => $atributos[$c] !== null)) {
            $atributos['data_atualizacao_condicao'] = now();
        }

        return $atributos;
    }
}
