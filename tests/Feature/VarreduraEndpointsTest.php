<?php

namespace Tests\Feature;

use App\Models\Carro;
use App\Models\Eixo;
use App\Models\Frota;
use App\Models\InstalacaoMotor;
use App\Models\InstalacaoRodeiro;
use App\Models\MotivoRetirada;
use App\Models\Motor;
use App\Models\PendenciaEquipamento;
use App\Models\Rodeiro;
use App\Models\Trem;
use App\Models\User;
use Database\Seeders\EquipamentosIniciaisSeeder;
use Database\Seeders\EstruturaFrotasSeeder;
use Database\Seeders\HistoricoSubstituicoesSeeder;
use Database\Seeders\MotivosRetiradaSeeder;
use Database\Seeders\PendenciasDemonstracaoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Varredura de todos os endpoints com os quatro perfis (visitante, técnico,
 * gestor e administrador) sobre a carga de demonstração completa.
 *
 * Fases: (1) matriz de acesso de cada rota x perfil; (2) fluxos completos de
 * escrita; (3) entradas inválidas, filtros e recursos inexistentes.
 * O resultado detalhado é gravado em JSON (VARREDURA_SAIDA) para o relatório.
 */
class VarreduraEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private array $usuarios = [];
    private array $resultados = [];

    public function test_varredura_de_todos_os_endpoints(): void
    {
        $inicio = microtime(true);
        foreach (['administrador', 'gestor', 'tecnico'] as $perfil) {
            $this->usuarios[$perfil] = User::factory()->create(['perfil' => $perfil, 'email' => "{$perfil}@varredura.test"]);
        }
        $this->seed(EstruturaFrotasSeeder::class);
        $this->seed(EquipamentosIniciaisSeeder::class);
        $this->seed(MotivosRetiradaSeeder::class);
        $this->seed(PendenciasDemonstracaoSeeder::class);
        $this->seed(HistoricoSubstituicoesSeeder::class);
        $tempoCarga = round(microtime(true) - $inicio, 1);

        $f = $this->fixtures();
        $this->faseMatrizDeAcesso($f);
        $this->faseFluxos($f);
        $this->faseEntradasInvalidas($f);

        $saida = getenv('VARREDURA_SAIDA') ?: storage_path('app/varredura.json');
        file_put_contents($saida, json_encode([
            'carga' => [
                'tempo_s' => $tempoCarga,
                'frotas' => Frota::count(), 'trens' => Trem::count(), 'carros' => Carro::count(), 'eixos' => Eixo::count(),
                'rodeiros' => Rodeiro::count(), 'motores' => Motor::count(), 'pendencias' => PendenciaEquipamento::count(),
            ],
            'rotas' => count($this->rotasDaAplicacao()),
            'resultados' => $this->resultados,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $falhas = array_filter($this->resultados, fn ($r) => !$r['ok']);
        $this->assertSame([], array_values(array_map(fn ($r) => "{$r['fase']} | {$r['metodo']} {$r['uri']} [{$r['perfil']}] {$r['obs']}", $falhas)));
    }

    /** IDs reais da carga de demonstração e recursos descartáveis para exclusão. */
    private function fixtures(): array
    {
        $eixoOcupado = Eixo::whereHas('instalacoesRodeiros', fn ($q) => $q->whereNull('data_retirada'))
            ->whereHas('instalacoesMotores', fn ($q) => $q->whereNull('data_retirada'))
            ->with('carro.trem.frota')->firstOrFail();

        // Estrutura nova (trem sem carros) para exclusões e instalação em eixo vazio.
        $frotaDescartavel = Frota::create(['codigo' => 'ZD', 'ativa' => true]);
        $tremDescartavel = Trem::create(['frota_id' => $frotaDescartavel->id, 'codigo' => 'ZD01', 'ativo' => true]);
        $frotaVazia = Frota::create(['codigo' => 'ZV', 'ativa' => true]);
        $tremVazio = Trem::create(['frota_id' => $frotaVazia->id, 'codigo' => 'ZV01', 'ativo' => true]);
        $carroDescartavel = Carro::create(['trem_id' => $tremDescartavel->id, 'codigo' => 'ZD011', 'posicao' => 1, 'ativo' => true]);
        $eixoVazio = Eixo::create(['carro_id' => $carroDescartavel->id, 'numero' => 1, 'ativo' => true]);
        $carroParaExcluir = Carro::create(['trem_id' => $tremDescartavel->id, 'codigo' => 'ZD012', 'posicao' => 2, 'ativo' => true]);
        Eixo::create(['carro_id' => $carroParaExcluir->id, 'numero' => 1, 'ativo' => true]);

        return [
            'frota' => $eixoOcupado->carro->trem->frota,
            'trem' => $eixoOcupado->carro->trem,
            'carro' => $eixoOcupado->carro,
            'eixo' => $eixoOcupado,
            'eixo_vazio' => $eixoVazio,
            'rodeiro' => Rodeiro::where('status', 'estoque')->firstOrFail(),
            'motor' => Motor::where('status', 'estoque')->firstOrFail(),
            'pendencia' => PendenciaEquipamento::where('situacao', 'aberta')->firstOrFail(),
            'pendencia_resolvida' => PendenciaEquipamento::where('situacao', 'resolvida')->firstOrFail(),
            'frota_vazia' => $frotaVazia,
            'trem_vazio' => $tremVazio,
            'trem_descartavel' => $tremDescartavel,
            'carro_descartavel' => $carroParaExcluir,
        ];
    }

    private function rotasDaAplicacao(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => !Str::startsWith($r->uri(), ['_', 'up', 'storage', 'sanctum']))
            ->values()->all();
    }

    /** Fase 1: cada rota x perfil, com parâmetros reais e corpo vazio. */
    private function faseMatrizDeAcesso(array $f): void
    {
        $parametros = [
            'carro' => fn ($metodo) => $metodo === 'DELETE' ? $f['carro_descartavel']->id : $f['carro']->id,
            'eixo' => fn ($metodo, $uri) => str_contains($uri, 'instalar') ? $f['eixo_vazio']->id : $f['eixo']->id,
            'frota' => fn ($metodo) => $metodo === 'DELETE' ? $f['frota_vazia']->id : $f['frota']->id,
            'trem' => fn ($metodo) => $metodo === 'DELETE' ? $f['trem_vazio']->id : $f['trem']->id,
            'pendencia' => fn () => $f['pendencia']->id,
            'tipo' => fn () => 'rodeiro',
            'id' => fn () => $f['rodeiro']->id,
        ];

        // Exclusões só são feitas por último, para não remover dados usados pelas outras rotas.
        $rotas = collect($this->rotasDaAplicacao())->sortBy(fn ($r) => in_array('DELETE', $r->methods()) ? 1 : 0);

        foreach ($rotas as $rota) {
            $metodo = collect($rota->methods())->reject(fn ($m) => $m === 'HEAD')->first();
            $uri = '/' . ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $parametros[$m[1]]($metodo, $rota->uri()), $rota->uri()), '/');
            $middleware = $rota->gatherMiddleware();
            $perfilMw = collect($middleware)->first(fn ($m) => str_starts_with($m, 'perfil:'));
            $permitidos = $perfilMw ? explode(',', substr($perfilMw, 7)) : ['administrador', 'gestor', 'tecnico'];
            $exigeLogin = in_array('auth', $middleware, true);
            $soVisitante = in_array('guest', $middleware, true);

            foreach (['visitante', 'tecnico', 'gestor', 'administrador'] as $perfil) {
                // Exclusão real só uma vez: perfis sem permissão primeiro, administrador por último.
                $r = $this->chamar('1. Matriz de acesso', $perfil, $metodo, $uri, []);
                $status = $r['status'];
                if ($soVisitante) {
                    $esperado = $perfil === 'visitante' ? 'acesso' : 'redireciona (já autenticado)';
                    $ok = $perfil === 'visitante' ? $status !== 500 && $status !== 403 : $status === 302;
                } elseif ($rota->uri() === '/') {
                    // Raiz: visitante vai ao login; autenticado vai ao dashboard.
                    $esperado = $perfil === 'visitante' ? 'redireciona ao login' : 'redireciona ao dashboard';
                    $ok = $status === 302 && str_ends_with((string) $r['destino'], $perfil === 'visitante' ? '/login' : '/dashboard');
                } elseif ($rota->getName() === 'logout' && $perfil !== 'visitante') {
                    $esperado = 'encerra a sessão e volta ao login';
                    $ok = $status === 302 && str_ends_with((string) $r['destino'], '/login');
                } elseif ($rota->getName() === 'importacoes.periodicidade.exportar' && $perfil === 'administrador') {
                    // Sem importação na sessão não há relatório: volta à tela com aviso.
                    $esperado = 'volta à importação com aviso';
                    $ok = $status === 302 && str_ends_with((string) $r['destino'], '/importacoes/periodicidade');
                } elseif ($exigeLogin && $perfil === 'visitante') {
                    $esperado = 'redireciona ao login';
                    $ok = $status === 302 && str_ends_with((string) $r['destino'], '/login');
                } elseif ($exigeLogin && !in_array($perfil, $permitidos, true)) {
                    $esperado = '403 negado';
                    $ok = $status === 403;
                } else {
                    $esperado = 'acesso';
                    $ok = !in_array($status, [403, 404, 405, 500], true)
                        && !($status === 302 && str_ends_with((string) $r['destino'], '/login'));
                }
                $this->registrar($r, $ok, $esperado, $rota->getName());
            }
        }
    }

    /** Fase 2: fluxos completos de escrita e downloads, com efeito conferido no banco. */
    private function faseFluxos(array $f): void
    {
        $fase = '2. Fluxos';
        $admin = 'administrador';

        // Autenticação.
        $r = $this->chamar($fase, 'visitante', 'POST', '/login', ['email' => 'tecnico@varredura.test', 'password' => 'password']);
        $this->registrar($r, $r['status'] === 302 && str_ends_with((string) $r['destino'], '/dashboard'), 'login válido → dashboard');
        $r = $this->chamar($fase, 'visitante', 'POST', '/login', ['email' => 'tecnico@varredura.test', 'password' => 'senha-errada']);
        $this->registrar($r, $r['status'] === 302 && $r['erros'] !== [], 'senha errada → erro');
        $r = $this->chamar($fase, 'tecnico', 'POST', '/logout');
        $this->registrar($r, $r['status'] === 302, 'logout → redireciona');

        // Frotas e trens.
        $r = $this->chamar($fase, $admin, 'POST', '/frotas', ['codigo' => 'ZN', 'descricao' => 'Frota varredura', 'ativa' => 1]);
        $frota = Frota::where('codigo', 'ZN')->first();
        $this->registrar($r, $frota !== null && $r['erros'] === [], 'cria frota');
        $r = $this->chamar($fase, $admin, 'PUT', "/frotas/{$frota->id}", ['codigo' => 'ZN', 'descricao' => 'Editada', 'ativa' => 1]);
        $this->registrar($r, $frota->fresh()->descricao === 'Editada', 'edita frota');
        $r = $this->chamar($fase, $admin, 'POST', '/trens', ['frota_id' => $frota->id, 'codigo' => 'ZN01', 'ativo' => 1]);
        $trem = Trem::where('codigo', 'ZN01')->first();
        $this->registrar($r, $trem !== null && str_contains((string) $r['destino'], "/trens/{$trem->id}/editar"), 'cria trem → abre edição');
        $r = $this->chamar($fase, $admin, 'GET', "/trens/{$trem->id}/editar");
        $this->registrar($r, $r['status'] === 200, 'abre edição do trem novo');
        $r = $this->chamar($fase, $admin, 'PUT', "/trens/{$trem->id}", ['frota_id' => $frota->id, 'codigo' => 'ZN01', 'descricao' => 'Trem varredura', 'ativo' => 1]);
        $this->registrar($r, $trem->fresh()->descricao === 'Trem varredura', 'edita trem');

        // Carros.
        $r = $this->chamar($fase, $admin, 'POST', "/trens/{$trem->id}/carros/gerar", ['quantidade' => 6, 'eixos_por_carro' => 4]);
        $this->registrar($r, $trem->carros()->count() === 6 && Eixo::whereIn('carro_id', $trem->carros()->pluck('id'))->count() === 24, 'gera 6 carros com 24 eixos');
        $r = $this->chamar($fase, $admin, 'POST', "/trens/{$trem->id}/carros", ['novo_eixos' => 2]);
        $setimo = $trem->carros()->where('posicao', 7)->first();
        $this->registrar($r, $setimo?->codigo === 'ZN017' && $setimo->eixos()->count() === 2, 'adiciona 7º carro');
        $r = $this->chamar($fase, $admin, 'PUT', "/carros/{$setimo->id}", ['codigo' => 'ZN01R', 'descricao' => 'Reboque', 'ativo' => 0]);
        $this->registrar($r, $setimo->fresh()->codigo === 'ZN01R' && !$setimo->fresh()->ativo, 'edita carro');
        $r = $this->chamar($fase, $admin, 'DELETE', "/carros/{$setimo->id}");
        $this->registrar($r, Carro::find($setimo->id) === null, 'exclui carro sem uso');
        $r = $this->chamar($fase, $admin, 'DELETE', "/carros/{$f['carro']->id}");
        $this->registrar($r, Carro::find($f['carro']->id) !== null && $r['erros'] !== [], 'recusa excluir carro em uso');
        $r = $this->chamar($fase, $admin, 'DELETE', "/trens/{$trem->id}");
        $this->registrar($r, Trem::find($trem->id) !== null && $r['erros'] !== [], 'recusa excluir trem com carros');
        $r = $this->chamar($fase, $admin, 'DELETE', "/frotas/{$frota->id}");
        $this->registrar($r, Frota::find($frota->id) !== null && $r['erros'] !== [], 'recusa excluir frota com trens');

        // Equipamentos.
        $r = $this->chamar($fase, $admin, 'POST', '/equipamentos', ['tipo' => 'rodeiro', 'numero_serie' => 'rd-varredura-1', 'status' => 'estoque', 'diametro_lr' => '800', 'diametro_lo' => '801']);
        $novoRodeiro = Rodeiro::where('numero_serie', 'RD-VARREDURA-1')->first();
        $this->registrar($r, $novoRodeiro !== null, 'cadastra rodeiro (série normalizada em maiúsculas)');
        $r = $this->chamar($fase, $admin, 'POST', '/equipamentos', ['tipo' => 'motor', 'numero_serie' => 'MT-VARREDURA-1', 'status' => 'estoque', 'periodicidade' => '10']);
        $novoMotor = Motor::where('numero_serie', 'MT-VARREDURA-1')->first();
        $this->registrar($r, $novoMotor !== null, 'cadastra motor');
        $r = $this->chamar($fase, $admin, 'POST', '/equipamentos', ['tipo' => 'rodeiro', 'numero_serie' => 'RD-VARREDURA-1', 'status' => 'estoque']);
        $this->registrar($r, $r['erros'] !== [], 'recusa série duplicada');
        $r = $this->chamar($fase, $admin, 'GET', "/equipamentos/rodeiro/{$novoRodeiro->id}/editar");
        $this->registrar($r, $r['status'] === 200, 'abre edição do rodeiro');
        $r = $this->chamar($fase, $admin, 'PUT', "/equipamentos/rodeiro/{$novoRodeiro->id}", ['numero_serie' => 'RD-VARREDURA-1', 'status' => 'estoque', 'diametro_lr' => '790', 'diametro_lo' => '791', 'periodicidade' => '20']);
        $this->registrar($r, (float) $novoRodeiro->fresh()->diametro_lr === 790.0, 'edita rodeiro');

        // Instalação em eixo vazio e substituição.
        $eixoNovo = Eixo::whereIn('carro_id', $trem->carros()->pluck('id'))->orderBy('id')->first();
        $r = $this->chamar($fase, 'tecnico', 'POST', "/eixos/{$eixoNovo->id}/instalar/rodeiro", ['numero_serie_estoque' => 'RD-VARREDURA-1', 'data_instalacao' => now()->format('Y-m-d')]);
        $this->registrar($r, $novoRodeiro->fresh()->status === 'instalado', 'técnico instala rodeiro em eixo vazio');
        $r = $this->chamar($fase, 'tecnico', 'POST', "/eixos/{$eixoNovo->id}/instalar/motor", ['numero_serie_entrada' => 'MT-VARREDURA-1', 'data_instalacao' => now()->format('Y-m-d')]);
        $this->registrar($r, $novoMotor->fresh()->status === 'instalado', 'técnico instala motor em eixo vazio');
        $r = $this->chamar($fase, 'tecnico', 'POST', "/eixos/{$eixoNovo->id}/instalar/rodeiro", ['numero_serie_entrada' => $f['rodeiro']->numero_serie, 'data_instalacao' => now()->format('Y-m-d')]);
        $this->registrar($r, $r['erros'] !== [], 'recusa instalar em eixo ocupado');

        $atual = InstalacaoMotor::where('eixo_id', $f['eixo']->id)->whereNull('data_retirada')->with('motor')->first();
        $motivoMotor = MotivoRetirada::where('tipo_equipamento', 'motor')->where('ativo', true)->first();
        $r = $this->chamar($fase, 'tecnico', 'POST', "/eixos/{$f['eixo']->id}/substituir/motor", [
            'numero_serie_saida' => $atual->motor->numero_serie, 'numero_serie_estoque' => $f['motor']->numero_serie,
            'data_movimentacao' => now()->format('Y-m-d'), 'motivo_retirada_id' => $motivoMotor->id,
        ]);
        $this->registrar($r, $f['motor']->fresh()->status === 'instalado' && $atual->motor->fresh()->status === 'em_manutencao', 'técnico substitui motor');
        $r = $this->chamar($fase, $admin, 'GET', "/eixos/{$f['eixo']->id}/historico");
        $this->registrar($r, $r['status'] === 200 && str_contains($r['corpo'], $f['motor']->numero_serie), 'histórico mostra a substituição');

        // Pendências.
        $motivoRodeiro = MotivoRetirada::where('tipo_equipamento', 'rodeiro')->where('ativo', true)->first();
        $eixoPend = $f['eixo'];
        $antes = PendenciaEquipamento::count();
        $r = $this->chamar($fase, 'gestor', 'POST', '/pendencias', [
            'frota_id' => $eixoPend->carro->trem->frota_id, 'trem_id' => $eixoPend->carro->trem_id, 'carro_id' => $eixoPend->carro_id,
            'eixo_id' => $eixoPend->id, 'tipo' => 'rodeiro', 'motivo_retirada_id' => $motivoRodeiro->id, 'prioridade' => 'alta',
            'observacoes' => 'Registrada pela varredura',
        ]);
        $nova = PendenciaEquipamento::latest('id')->first();
        $this->registrar($r, PendenciaEquipamento::count() === $antes + 1, 'gestor registra pendência');
        $r = $this->chamar($fase, 'gestor', 'GET', "/pendencias/{$nova->id}/editar");
        $this->registrar($r, $r['status'] === 200, 'abre edição da pendência');
        $r = $this->chamar($fase, 'tecnico', 'PUT', "/pendencias/{$nova->id}", ['motivo_retirada_id' => $motivoRodeiro->id, 'prioridade' => 'critica', 'observacoes' => 'Editada']);
        $this->registrar($r, $nova->fresh()->prioridade === 'critica', 'técnico edita pendência');
        $r = $this->chamar($fase, $admin, 'GET', "/pendencias/{$f['pendencia_resolvida']->id}/editar");
        $this->registrar($r, $r['status'] !== 500 && $r['status'] !== 200, 'pendência resolvida não abre edição', null, "status {$r['status']}");

        // Importação: modelo preenchido → importação → relatório CSV.
        $r = $this->chamar($fase, $admin, 'GET', '/importacoes/periodicidade/modelo.csv?modelo=exemplo');
        $this->registrar($r, $r['status'] === 200 && str_contains($r['tipo'], 'text/csv'), 'baixa modelo de exemplo');
        $r = $this->chamar($fase, $admin, 'GET', '/importacoes/periodicidade/modelo.csv?trem=' . $f['trem']->codigo);
        $linhas = array_values(array_filter(explode("\n", substr($r['corpo'], 3))));
        $this->registrar($r, $r['status'] === 200 && count($linhas) > 1, 'baixa modelo preenchido do trem ' . $f['trem']->codigo, null, (count($linhas) - 1) . ' linhas');
        // Simula salvar no Excel: tira a proteção ="…" e usa data no formato pt-BR.
        $csv = implode("\n", array_map(fn ($l) => implode(';', array_map(
            fn ($c) => preg_replace('/^="(.*)"$/sD', '$1', $c), str_getcsv($l, ';', '"', '\\')
        )), $linhas));
        $csv = preg_replace('/;\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/m', ';' . now()->addMinute()->format('d/m/Y H:i'), $csv);
        // Sem nenhuma edição: campos vazios (equipamentos sem medição) mantêm o valor atual.
        $vazios = substr_count($csv, ';;');
        $r = $this->chamar($fase, $admin, 'POST', '/importacoes/periodicidade', ['arquivo' => UploadedFile::fake()->createWithContent('modelo.csv', $csv)]);
        $this->registrar($r, $r['status'] === 302 && $r['erros'] === [], 'importa planilha sem preencher medições vazias', null,
            $r['erros'] ? 'recusada: ' . $r['erros'][0] : "aceita ({$vazios} campo(s) vazio(s) mantidos)");
        $csv = preg_replace('/;\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/m', ';' . now()->addMinutes(2)->format('d/m/Y H:i'), $csv);
        // A pessoa preenche as medições vazias (diâmetros e periodicidades) e importa.
        $csv = implode("\n", array_map(function ($linha) {
            $c = explode(';', $linha);
            foreach ([5 => '800.00', 6 => '800.00', 7 => '50.00', 9 => '50.00'] as $i => $valor) {
                if (isset($c[$i]) && $c[$i] === '') {
                    $c[$i] = $valor;
                }
            }
            return implode(';', $c);
        }, explode("\n", $csv)));
        $r = $this->chamar($fase, $admin, 'POST', '/importacoes/periodicidade', ['arquivo' => UploadedFile::fake()->createWithContent('modelo.csv', $csv)]);
        $this->registrar($r, $r['status'] === 302 && $r['erros'] === [], 'importa planilha salva pelo Excel (medições preenchidas)', null, $r['erros'][0] ?? '');
        // O relatório fica vinculado à sessão de quem importou.
        $r = $this->chamar($fase, $admin, 'GET', '/importacoes/periodicidade/relatorio.csv', [], true);
        $this->registrar($r, $r['status'] === 200 && str_contains($r['tipo'], 'csv'), 'exporta relatório da importação');

        // Usuários.
        $r = $this->chamar($fase, $admin, 'POST', '/usuarios', ['name' => 'Novo Técnico', 'email' => 'novo@varredura.test', 'perfil' => 'tecnico', 'password' => 'SenhaForte123', 'password_confirmation' => 'SenhaForte123']);
        $this->registrar($r, User::where('email', 'novo@varredura.test')->exists(), 'cria usuário');
        $r = $this->chamar($fase, 'visitante', 'POST', '/login', ['email' => 'novo@varredura.test', 'password' => 'SenhaForte123']);
        $this->registrar($r, $r['status'] === 302 && str_ends_with((string) $r['destino'], '/dashboard'), 'novo usuário consegue entrar');
    }

    /** Fase 3: recursos inexistentes, parâmetros inválidos e filtros. */
    private function faseEntradasInvalidas(array $f): void
    {
        $fase = '3. Entradas inválidas e filtros';
        $admin = 'administrador';
        $f['carro'] = Carro::findOrFail($f['carro']->id);

        foreach ([
            ['GET', '/frotas/999999/editar'], ['GET', '/trens/999999/editar'], ['PUT', '/carros/999999'],
            ['GET', '/eixos/999999/historico'], ['GET', '/pendencias/999999/editar'],
            ['GET', '/equipamentos/rodeiro/999999/editar'], ['GET', '/equipamentos/abc/1/editar'],
            ['GET', "/eixos/{$f['eixo']->id}/substituir/abc"], ['GET', "/eixos/{$f['eixo']->id}/instalar/abc"],
        ] as [$metodo, $uri]) {
            $r = $this->chamar($fase, $admin, $metodo, $uri);
            $this->registrar($r, $r['status'] === 404, '404');
        }

        $codigos = ['frota' => $f['frota']->codigo, 'trem' => $f['trem']->codigo, 'carro' => $f['carro']->codigo];
        $consultas = [
            '/equipamentos?tipo=rodeiro&status=instalado&frota=' . $codigos['frota'],
            '/equipamentos?tipo=motor&condicao=periodicidade_vencida&ordenar=periodicidade&direcao=desc',
            '/equipamentos?condicao=diametro_critico',
            '/equipamentos?condicao=sem_medicao&ordenar=campo_inexistente',
            '/equipamentos/hierarquica?frota_id=' . $f['frota']->id,
            '/equipamentos/hierarquica?frota_id=' . $f['frota']->id . '&trem_id=' . $f['trem']->id,
            '/equipamentos/hierarquica?frota_id=' . $f['frota']->id . '&trem_id=' . $f['trem']->id . '&carro_id=' . $f['carro']->id,
            '/pendencias?situacao=aberta&tipo=rodeiro&prioridade=critica&por_pagina=50',
            '/pendencias?frota=' . $codigos['frota'] . '&trem=' . $codigos['trem'] . '&carro=' . $codigos['carro'],
            '/pendencias?situacao=resolvida&inicio=2026-01-01&fim=2026-12-31',
            '/pendencias/criar?frota_id=' . $f['frota']->id . '&trem_id=' . $f['trem']->id . '&carro_id=' . $f['carro']->id . '&eixo_id=' . $f['eixo']->id . '&tipo=motor',
            '/ranking?tipo=motor&p_frota=' . $codigos['frota'] . '&p_prioridade=alta',
            '/ranking?d_frota=' . $codigos['frota'] . '&d_trem=' . $codigos['trem'] . '&r_carro=' . $codigos['carro'],
            '/indicadores?frota=' . $codigos['frota'] . '&trem=' . $codigos['trem'] . '&tipo=rodeiro',
            '/indicadores/historico?inicio=2026-01-01&fim=2026-12-31&tipo=motor',
            '/indicadores/historico/imprimir?frota=' . $codigos['frota'],
            '/importacoes/periodicidade/modelo.csv?frota=' . $codigos['frota'] . '&carro=' . $codigos['carro'],
        ];
        foreach ($consultas as $uri) {
            foreach (['administrador', 'tecnico'] as $perfil) {
                if (str_starts_with($uri, '/importacoes') && $perfil !== 'administrador') {
                    continue;
                }
                $r = $this->chamar($fase, $perfil, 'GET', $uri);
                $this->registrar($r, $r['status'] === 200, 'filtro válido → 200');
            }
        }

        foreach ([
            '/equipamentos?tipo=xyz&status=quebrado', '/pendencias?por_pagina=7&fim=2020-01-01&inicio=2026-01-01',
            '/pendencias?frota=NAO-EXISTE', '/ranking?p_prioridade=urgente', '/indicadores?inicio=31/12/2026',
            '/indicadores?trem=' . $codigos['trem'] . '&carro=CARRO-DE-OUTRO', '/equipamentos/hierarquica?frota_id=abc',
            '/equipamentos/hierarquica?frota_id=' . $f['frota']->id . '&trem_id=999999',
        ] as $uri) {
            $r = $this->chamar($fase, $admin, 'GET', $uri);
            $this->registrar($r, in_array($r['status'], [302, 422], true) || ($r['status'] === 200 && $r['erros'] !== []), 'filtro inválido → recusado sem erro 500', null, "status {$r['status']}");
        }

        // Combinação de filtros inconsistente (trem de outra frota) não pode quebrar a página.
        $outraFrota = Frota::where('id', '!=', $f['frota']->id)->whereHas('trens')->first();
        $r = $this->chamar($fase, $admin, 'GET', '/equipamentos/hierarquica?frota_id=' . $outraFrota->id . '&trem_id=' . $f['trem']->id);
        $this->registrar($r, $r['status'] !== 500, 'trem de outra frota na hierárquica → sem erro 500', null, "status {$r['status']}");

        // Uploads inválidos na importação.
        foreach ([
            'arquivo vazio' => '', 'cabeçalho errado' => "a;b;c\n1;2;3",
            'série inexistente' => "frota;trem;carro;posicao;serie_rodeiro;diametro_lr;diametro_lo;periodicidade;serie_motor;periodicidade_motor;data_atualizacao\nI;I01;I011;1;RD-NAO;800;800;10;MT-NAO;10;2026-12-01 10:00:00",
        ] as $caso => $conteudo) {
            $r = $this->chamar($fase, $admin, 'POST', '/importacoes/periodicidade', ['arquivo' => UploadedFile::fake()->createWithContent('x.csv', $conteudo)]);
            $this->registrar($r, $r['status'] === 302 && $r['erros'] !== [], "importação recusada ({$caso})", null, $r['erros'][0] ?? '');
        }
        $r = $this->chamar($fase, $admin, 'POST', '/importacoes/periodicidade', ['arquivo' => UploadedFile::fake()->create('foto.png', 10, 'image/png')]);
        $this->registrar($r, $r['status'] === 302 && $r['erros'] !== [], 'importação recusada (arquivo não CSV)', null, $r['erros'][0] ?? '');

        // Valores fora dos limites e textos longos.
        foreach ([
            ['POST', '/frotas', ['codigo' => str_repeat('X', 50)]],
            ['POST', '/trens', ['frota_id' => 999999, 'codigo' => 'ZZ']],
            ['POST', "/trens/{$f['trem']->id}/carros/gerar", ['quantidade' => 500, 'eixos_por_carro' => 4]],
            ['POST', '/equipamentos', ['tipo' => 'rodeiro', 'numero_serie' => 'RD com espaço!', 'status' => 'estoque']],
            ['POST', '/equipamentos', ['tipo' => 'motor', 'numero_serie' => 'MT-X', 'status' => 'instalado']],
            ['POST', '/usuarios', ['name' => 'X', 'email' => 'invalido', 'perfil' => 'root', 'password' => '1', 'password_confirmation' => '2']],
            ['POST', "/eixos/{$f['eixo']->id}/substituir/rodeiro", ['numero_serie_saida' => 'ERRADA', 'numero_serie_entrada' => 'RD-X', 'data_movimentacao' => '2099-01-01', 'motivo_retirada_id' => 1]],
            ['PUT', "/pendencias/{$f['pendencia']->id}", ['motivo_retirada_id' => 999999, 'prioridade' => 'alta']],
        ] as [$metodo, $uri, $dados]) {
            $r = $this->chamar($fase, $admin, $metodo, $uri, $dados);
            $this->registrar($r, $r['status'] === 302 && $r['erros'] !== [], 'dados inválidos → erro de validação', null, $r['erros'][0] ?? "status {$r['status']}");
        }
    }

    private function chamar(string $fase, string $perfil, string $metodo, string $uri, array $dados = [], bool $manterSessao = false): array
    {
        $this->app['auth']->forgetGuards();
        if ($perfil !== 'visitante') {
            $this->actingAs($this->usuarios[$perfil]);
        }
        if (!$manterSessao) {
            $this->flushSession();
        }

        $inicio = microtime(true);
        $resposta = $this->call($metodo, $uri, $dados, [], array_filter($dados, fn ($v) => $v instanceof UploadedFile), ['HTTP_ACCEPT' => 'text/html']);
        $ms = (int) round((microtime(true) - $inicio) * 1000);
        $sessao = $resposta->baseResponse->isRedirection() ? session('errors') : null;
        $corpo = method_exists($resposta->baseResponse, 'getFile') ? '' : (string) ($resposta->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $resposta->streamedContent() : $resposta->getContent());
        $excecao = $resposta->exception ?? null;

        return [
            'fase' => $fase, 'perfil' => $perfil, 'metodo' => $metodo, 'uri' => $uri, 'status' => $resposta->getStatusCode(),
            'destino' => $resposta->headers->get('Location'), 'tipo' => (string) $resposta->headers->get('Content-Type'),
            'erros' => $sessao ? array_values($sessao->getBag('default')->all() ?: collect($sessao->getBags())->flatMap->all()->all()) : [],
            'excecao' => $excecao && $resposta->getStatusCode() >= 500
                ? class_basename($excecao) . ': ' . Str::limit($excecao->getMessage(), 300) . ' @ ' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $excecao->getFile()) . ':' . $excecao->getLine()
                : null,
            'ms' => $ms, 'corpo' => $corpo,
        ];
    }

    private function registrar(array $r, bool $ok, string $esperado, ?string $rota = null, string $obs = ''): void
    {
        if ($r['status'] >= 500) {
            $ok = false;
        }
        unset($r['corpo']);
        $r['ok'] = $ok;
        $r['esperado'] = $esperado;
        $r['rota'] = $rota;
        $r['obs'] = $obs ?: ($r['excecao'] ?? ($r['erros'][0] ?? ''));
        $this->resultados[] = $r;
    }
}
