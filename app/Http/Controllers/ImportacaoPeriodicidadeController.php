<?php

namespace App\Http\Controllers;

use App\Models\Frota;
use App\Models\Trem;
use App\Services\ImportacaoPeriodicidadeCsvService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Interface de importação e consulta do último relatório processado.
 *
 * O relatório fica temporariamente no cache de arquivos (2 horas), e não
 * na sessão: um CSV com 600 ou 10.000 linhas não cabe em cookie de sessão.
 */
class ImportacaoPeriodicidadeController extends Controller
{
    private const CHAVE_SESSAO = 'relatorio_importacao_csv';
    private const PREFIXO_CACHE = 'sgrm_importacao_csv_';

    /** Apresenta formulário e relatório disponível apenas ao usuário da sessão. */
    public function create(Request $request): View
    {
        $relatorio = $this->relatorioDaSessao($request);

        // Frotas e trens alimentam os filtros do download do modelo preenchido.
        return view('importacoes.periodicidade', [
            'relatorio' => $relatorio,
            'frotas' => Frota::orderBy('codigo')->get(),
            'trens' => Trem::with(['frota', 'carros' => fn ($q) => $q->orderBy('posicao')])->orderBy('codigo')->get(),
            'filtros' => [],
        ]);
    }

    /** Importa o CSV e gera um relatório individual por linha. */
    public function store(
        Request $request,
        ImportacaoPeriodicidadeCsvService $importacao
    ): RedirectResponse {
        $dados = $request->validate([
            'arquivo' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        // O serviço retorna resultados somente depois de concluir a transação.
        // Se a importação lançar erro, nenhum relatório de sucesso é gerado.
        $resultado = $importacao->importar($dados['arquivo']);
        $token = Str::random(40);

        Cache::store('file')->put(
            self::PREFIXO_CACHE . $token,
            $resultado,
            now()->addHours(2)
        );

        // Armazena somente a chave; os milhares de detalhes ficam no cache.
        $request->session()->put(self::CHAVE_SESSAO, $token);

        return redirect()->route('importacoes.periodicidade.create')
            ->with('success', sprintf(
                'Importação processada: %d linha(s); rodeiros atualizados: %d; motores atualizados: %d. Linhas com alguma atualização: %d.',
                $resultado['linhas'], $resultado['rodeiros_atualizados'],
                $resultado['motores_atualizados'], $resultado['atualizados']
            ));
    }

    /**
     * Exporta os resultados completos em CSV sem recriar a importação.
     * A autorização continua protegida pelo middleware da rota e pelo token
     * específico da sessão, sem aceitar nome de arquivo pela URL.
     */
    public function exportar(Request $request): StreamedResponse|RedirectResponse
    {
        $relatorio = $this->relatorioDaSessao($request);
        // Sem importação na sessão (ou cache expirado): volta à tela com aviso, em vez de 404.
        if (!$relatorio) {
            return redirect()->route('importacoes.periodicidade.create')
                ->with('aviso', 'O relatório da importação não está disponível: ele expira com a sessão. Faça uma nova importação para gerá-lo.');
        }

        return response()->streamDownload(function () use ($relatorio): void {
            $saida = fopen('php://output', 'wb');

            // BOM torna os acentos legíveis no Excel, em especial no Windows.
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, [
                'linha', 'frota', 'trem', 'carro', 'posicao', 'serie_rodeiro',
                'diametro_lr', 'diametro_lo', 'periodicidade',
                'serie_motor', 'periodicidade_motor', 'data_atualizacao',
                'status_rodeiro', 'motivo_rodeiro', 'status_motor', 'motivo_motor',
            ], ';');

            foreach ($relatorio['detalhes'] as $item) {
                fputcsv($saida, [
                    $item['linha'], $item['frota'], $item['trem'], $item['carro'],
                    $item['posicao'], $item['serie_rodeiro'], $item['diametro_lr'],
                    $item['diametro_lo'], $item['periodicidade'],
                    $item['serie_motor'], $item['periodicidade_motor'],
                    $item['data_atualizacao'], $item['status_rodeiro'],
                    $item['motivo_rodeiro'], $item['status_motor'], $item['motivo_motor'],
                ], ';');
            }

            fclose($saida);
        }, 'SGRM_resultado_importacao_' . now()->format('Ymd_His') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Arquivo CSV modelo, no mesmo formato aceito pela importação.
     * - modelo=exemplo: cabeçalho e uma linha válida (posição real instalada);
     * - padrão: todas as posições instaladas, opcionalmente por frota/trem/carro,
     *   com as condições atuais para a pessoa apenas ajustar e importar.
     */
    public function modelo(Request $request, ImportacaoPeriodicidadeCsvService $importacao): StreamedResponse
    {
        $filtros = $request->validate([
            'modelo' => ['nullable', Rule::in(['exemplo', 'preenchido'])],
            'frota' => ['nullable', 'string', Rule::exists('frotas', 'codigo')],
            'trem' => ['nullable', 'string', Rule::exists('trens', 'codigo')],
            'carro' => ['nullable', 'string', Rule::exists('carros', 'codigo')],
        ]);

        $exemplo = ($filtros['modelo'] ?? 'preenchido') === 'exemplo';
        $linhas = $importacao->linhasModelo($exemplo ? [] : $filtros, $exemplo ? 1 : null);
        $sufixo = $exemplo ? 'exemplo' : implode('_', array_filter([
            'preenchido', $filtros['frota'] ?? null, $filtros['trem'] ?? null, $filtros['carro'] ?? null,
        ]));

        return response()->streamDownload(function () use ($importacao, $linhas): void {
            $saida = fopen('php://output', 'wb');
            // BOM: acentos e colunas corretas ao abrir no Excel (Windows).
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, $importacao->colunas(), ';');
            foreach ($linhas as $linha) {
                // Cada célula vai como texto para o Excel manter o formato aceito.
                fputcsv($saida, array_map([$importacao, 'celulaTextoExcel'], $linha), ';');
            }
            fclose($saida);
        }, 'SGRM_modelo_importacao_' . $sufixo . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Recupera o relatório temporário correspondente à sessão atual. */
    private function relatorioDaSessao(Request $request): ?array
    {
        $token = $request->session()->get(self::CHAVE_SESSAO);

        if (!is_string($token) || $token === '') {
            return null;
        }

        $resultado = Cache::store('file')->get(self::PREFIXO_CACHE . $token);

        return is_array($resultado) ? $resultado : null;
    }
}
