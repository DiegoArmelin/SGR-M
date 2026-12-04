<?php

namespace App\Http\Controllers;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\PendenciaEquipamento;
use App\Models\Trem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Carros de um trem, gerenciados na tela de edição do trem.
 *
 * Cada carro nasce com seus eixos (posições onde rodeiros e motores são
 * instalados). A posição é sempre a próxima livre na composição e o código
 * segue o padrão dos trens existentes: código do trem + posição (ex.: I011).
 */
class CarroController extends Controller
{
    /** Erros desta seção ficam separados dos erros do formulário do trem. */
    private const BAG = 'carros';

    private const MAX_POSICAO = 255;

    /** Adiciona um carro na próxima posição livre. */
    public function store(Request $request, Trem $trem): RedirectResponse
    {
        $dados = $request->validateWithBag(self::BAG, [
            'novo_codigo' => ['nullable', 'string', 'max:20', Rule::unique('carros', 'codigo')->where('trem_id', $trem->id)],
            'novo_descricao' => ['nullable', 'string', 'max:150'],
            'novo_eixos' => ['required', 'integer', 'min:1', 'max:8'],
        ], [], [
            'novo_codigo' => 'código do carro',
            'novo_descricao' => 'descrição',
            'novo_eixos' => 'quantidade de eixos',
        ]);

        $carro = DB::transaction(function () use ($trem, $dados) {
            $posicao = $this->proximaPosicao($trem);
            $codigo = trim($dados['novo_codigo'] ?? '') ?: $trem->codigo . $posicao;
            $this->garantirCodigoLivre($trem, $codigo);

            return $this->criarCarro($trem, $posicao, $codigo, $dados['novo_descricao'] ?? null, (int) $dados['novo_eixos']);
        });

        return $this->voltar($trem, "Carro {$carro->codigo} adicionado na posição {$carro->posicao} com {$dados['novo_eixos']} eixos.");
    }

    /** Gera vários carros de uma vez, com códigos no padrão trem + posição. */
    public function gerar(Request $request, Trem $trem): RedirectResponse
    {
        $dados = $request->validateWithBag(self::BAG, [
            'quantidade' => ['required', 'integer', 'min:1', 'max:20'],
            'eixos_por_carro' => ['required', 'integer', 'min:1', 'max:8'],
        ], [], [
            'quantidade' => 'quantidade de carros',
            'eixos_por_carro' => 'eixos por carro',
        ]);

        $criados = DB::transaction(function () use ($trem, $dados) {
            $posicao = $this->proximaPosicao($trem);
            $criados = [];
            for ($i = 0; $i < (int) $dados['quantidade']; $i++, $posicao++) {
                $this->garantirPosicaoValida($posicao);
                $codigo = $trem->codigo . $posicao;
                $this->garantirCodigoLivre($trem, $codigo);
                $criados[] = $this->criarCarro($trem, $posicao, $codigo, null, (int) $dados['eixos_por_carro'])->codigo;
            }
            return $criados;
        });

        return $this->voltar($trem, count($criados) . ' carro(s) gerado(s): ' . implode(', ', $criados) . '.');
    }

    /** Altera código, descrição e situação do carro. A posição não muda. */
    public function update(Request $request, Carro $carro): RedirectResponse
    {
        $dados = $request->validateWithBag(self::BAG, [
            'codigo' => ['required', 'string', 'max:20', Rule::unique('carros', 'codigo')->where('trem_id', $carro->trem_id)->ignore($carro->id)],
            'descricao' => ['nullable', 'string', 'max:150'],
            'ativo' => ['nullable', 'boolean'],
        ], [], ['codigo' => 'código do carro']);

        $carro->update([
            'codigo' => trim($dados['codigo']),
            'descricao' => $dados['descricao'] ?? null,
            'ativo' => $request->boolean('ativo'),
        ]);

        return $this->voltar($carro->trem, "Carro {$carro->codigo} atualizado.");
    }

    /**
     * Exclui o carro e seus eixos somente se nenhum eixo tiver instalação
     * (atual ou histórica) ou pendência; caso contrário, oriente desativar.
     */
    public function destroy(Carro $carro): RedirectResponse
    {
        $eixos = $carro->eixos()->pluck('id');
        $emUso = InstalacaoRodeiro::whereIn('eixo_id', $eixos)->exists()
            || InstalacaoMotor::whereIn('eixo_id', $eixos)->exists()
            || PendenciaEquipamento::whereIn('eixo_id', $eixos)->exists();

        if ($emUso) {
            return back()->withErrors([
                'exclusao' => "O carro {$carro->codigo} possui equipamentos instalados, histórico ou pendências. Desative-o se necessário.",
            ], self::BAG);
        }

        DB::transaction(function () use ($carro) {
            $carro->eixos()->delete();
            $carro->delete();
        });

        return $this->voltar($carro->trem, "Carro {$carro->codigo} excluído.");
    }

    private function criarCarro(Trem $trem, int $posicao, string $codigo, ?string $descricao, int $eixos): Carro
    {
        $carro = Carro::create([
            'trem_id' => $trem->id,
            'posicao' => $posicao,
            'codigo' => $codigo,
            'descricao' => $descricao,
            'ativo' => true,
        ]);

        for ($numero = 1; $numero <= $eixos; $numero++) {
            Eixo::create(['carro_id' => $carro->id, 'numero' => $numero, 'descricao' => 'Eixo ' . $numero, 'ativo' => true]);
        }

        return $carro;
    }

    /** Próxima posição após o último carro; bloqueia o trem para evitar posições repetidas. */
    private function proximaPosicao(Trem $trem): int
    {
        Trem::whereKey($trem->id)->lockForUpdate()->first();
        $posicao = (int) Carro::where('trem_id', $trem->id)->max('posicao') + 1;
        $this->garantirPosicaoValida($posicao);

        return $posicao;
    }

    private function garantirPosicaoValida(int $posicao): void
    {
        if ($posicao > self::MAX_POSICAO) {
            $this->falhar('O trem atingiu o limite de ' . self::MAX_POSICAO . ' carros.');
        }
    }

    private function garantirCodigoLivre(Trem $trem, string $codigo): void
    {
        if (Carro::where('trem_id', $trem->id)->where('codigo', $codigo)->exists()) {
            $this->falhar("Já existe um carro com o código {$codigo} neste trem.");
        }
    }

    private function falhar(string $mensagem): never
    {
        throw ValidationException::withMessages(['carros' => $mensagem])->errorBag(self::BAG);
    }

    private function voltar(Trem $trem, string $mensagem): RedirectResponse
    {
        return redirect()->to(route('trens.edit', $trem) . '#carros')->with('success_carros', $mensagem);
    }
}
