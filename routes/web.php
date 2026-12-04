<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ConsultaEquipamentosController;
use App\Http\Controllers\ConsultaHierarquicaController;
use App\Http\Controllers\EquipamentoController;
use App\Http\Controllers\FrotaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\CarroController;
use App\Http\Controllers\TremController;
use App\Http\Controllers\MovimentacaoEquipamentoController;
use App\Http\Controllers\PendenciaEquipamentoController;
use App\Http\Controllers\ImportacaoPeriodicidadeController;
use App\Http\Controllers\RankingPriorizacaoController;
use App\Http\Controllers\DashboardGerencialController;

/*
|--------------------------------------------------------------------------
| Rotas públicas
|--------------------------------------------------------------------------
*/

// Redireciona a página inicial para o login
// ou para o dashboard, se já estiver autenticado.
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

/*
|--------------------------------------------------------------------------
| Rotas de autenticação
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {

    // Exibir formulário de login.
    Route::get('/login', [
        LoginController::class,
        'showLoginForm'
    ])->name('login');

    // Processar autenticação.
    Route::post('/login', [
        LoginController::class,
        'login'
    ])->middleware('throttle:5,1')
      ->name('login.submit');

});

/*
|--------------------------------------------------------------------------
| Rotas protegidas
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    // Central de funcionalidades: a página inicial oferece atalhos por perfil.
    // O dashboard de indicadores permanece independente em /indicadores.
    Route::view('/dashboard', 'dashboard')
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('dashboard');

    // Consulta permitida aos três perfis autenticados.
    Route::get('/equipamentos', [ConsultaEquipamentosController::class, 'index'])
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('equipamentos.index');

    // Consulta hierárquica somente leitura, acessível aos três perfis.
    Route::get('/equipamentos/hierarquica', [ConsultaHierarquicaController::class, 'index'])
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('equipamentos.hierarquica');

    // Dashboard gerencial somente leitura, disponível aos três perfis.
    Route::get('/indicadores', [DashboardGerencialController::class, 'index'])
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('dashboard.gerencial');

    // Aba histórica e relatório imprimível preservam os filtros selecionados.
    Route::get('/indicadores/historico', [DashboardGerencialController::class, 'historico'])
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('dashboard.historico');
    Route::get('/indicadores/historico/imprimir', [DashboardGerencialController::class, 'imprimirHistorico'])
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('dashboard.historico.imprimir');

    // Ranking consolidado de pendências e condições: leitura para os três perfis.
    Route::get('/ranking', [RankingPriorizacaoController::class, 'index'])
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('ranking.index');

    // Histórico de instalações: consulta permitida a todos os perfis.
    Route::get('/eixos/{eixo}/historico', [MovimentacaoEquipamentoController::class, 'historico'])
        ->middleware('perfil:administrador,gestor,tecnico')
        ->name('equipamentos.historico');

    // Movimentação: apenas administrador ou técnico pode efetuar substituições.
    Route::middleware('perfil:administrador,tecnico')->group(function () {
        Route::get('/eixos/{eixo}/substituir/{tipo}', [MovimentacaoEquipamentoController::class, 'create'])
            ->name('equipamentos.movimentacao.create');
        Route::post('/eixos/{eixo}/substituir/{tipo}', [MovimentacaoEquipamentoController::class, 'store'])
            ->name('equipamentos.movimentacao.store');
        // Primeira instalação em eixo vazio (carros novos ou posições sem equipamento).
        Route::get('/eixos/{eixo}/instalar/{tipo}', [MovimentacaoEquipamentoController::class, 'instalarForm'])
            ->name('equipamentos.instalacao.create');
        Route::post('/eixos/{eixo}/instalar/{tipo}', [MovimentacaoEquipamentoController::class, 'instalar'])
            ->name('equipamentos.instalacao.store');
    });

    // Gestão de pendências: consulta, cadastro e resolução para os três perfis.
    Route::middleware('perfil:administrador,gestor,tecnico')->group(function () {
        Route::get('/pendencias', [PendenciaEquipamentoController::class, 'index'])->name('pendencias.index');
        Route::get('/pendencias/criar', [PendenciaEquipamentoController::class, 'create'])->name('pendencias.create');
        Route::post('/pendencias', [PendenciaEquipamentoController::class, 'store'])->name('pendencias.store');
        // Edição de motivo, prioridade e observações de pendências abertas.
        Route::get('/pendencias/{pendencia}/editar', [PendenciaEquipamentoController::class, 'edit'])
            ->whereNumber('pendencia')->name('pendencias.edit');
        Route::put('/pendencias/{pendencia}', [PendenciaEquipamentoController::class, 'update'])
            ->whereNumber('pendencia')->name('pendencias.update');
    });

    // Consulta de frotas e trens: todos os perfis autenticados.
    Route::middleware('perfil:administrador,gestor,tecnico')->group(function () {
        Route::get('/frotas', [FrotaController::class, 'index'])->name('frotas.index');
        Route::get('/trens', [TremController::class, 'index'])->name('trens.index');
    });

    // Importações de condições: alteração em massa restrita ao administrador.
    Route::middleware('perfil:administrador')->group(function () {
        Route::get('/importacoes/periodicidade', [ImportacaoPeriodicidadeController::class, 'create'])
            ->name('importacoes.periodicidade.create');
        Route::post('/importacoes/periodicidade', [ImportacaoPeriodicidadeController::class, 'store'])
            ->name('importacoes.periodicidade.store');
        // Exportação do último resultado acessível na sessão do administrador.
        Route::get('/importacoes/periodicidade/relatorio.csv', [ImportacaoPeriodicidadeController::class, 'exportar'])
            ->name('importacoes.periodicidade.exportar');
        // Arquivo modelo para download (exemplo ou preenchido com as posições instaladas).
        Route::get('/importacoes/periodicidade/modelo.csv', [ImportacaoPeriodicidadeController::class, 'modelo'])
            ->name('importacoes.periodicidade.modelo');
    });

    // Cadastros: somente administrador, com rotas estáticas antes das parametrizadas.
    Route::middleware('perfil:administrador')->group(function () {
        // Administração de usuários: somente consulta e cadastro, sem edição/exclusão.
        Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::get('/usuarios/criar', [UsuarioController::class, 'create'])->name('usuarios.create');
        Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');

        Route::get('/frotas/criar', [FrotaController::class, 'create'])->name('frotas.create');
        Route::post('/frotas', [FrotaController::class, 'store'])->name('frotas.store');
        Route::get('/frotas/{frota}/editar', [FrotaController::class, 'edit'])->name('frotas.edit');
        Route::put('/frotas/{frota}', [FrotaController::class, 'update'])->name('frotas.update');
        Route::delete('/frotas/{frota}', [FrotaController::class, 'destroy'])->name('frotas.destroy');
        // Equipamentos: cadastro e atualização de rodeiros e motores.
        Route::get('/equipamentos/criar', [EquipamentoController::class, 'create'])->name('equipamentos.create');
        Route::post('/equipamentos', [EquipamentoController::class, 'store'])->name('equipamentos.store');
        Route::get('/equipamentos/{tipo}/{id}/editar', [EquipamentoController::class, 'edit'])
            ->whereIn('tipo', ['rodeiro', 'motor'])->whereNumber('id')->name('equipamentos.edit');
        Route::put('/equipamentos/{tipo}/{id}', [EquipamentoController::class, 'update'])
            ->whereIn('tipo', ['rodeiro', 'motor'])->whereNumber('id')->name('equipamentos.update');
        Route::get('/trens/criar', [TremController::class, 'create'])->name('trens.create');
        Route::post('/trens', [TremController::class, 'store'])->name('trens.store');
        Route::get('/trens/{trem}/editar', [TremController::class, 'edit'])->name('trens.edit');
        Route::put('/trens/{trem}', [TremController::class, 'update'])->name('trens.update');
        Route::delete('/trens/{trem}', [TremController::class, 'destroy'])->name('trens.destroy');
        // Carros do trem (com seus eixos), gerenciados na edição do trem.
        Route::post('/trens/{trem}/carros', [CarroController::class, 'store'])->name('carros.store');
        Route::post('/trens/{trem}/carros/gerar', [CarroController::class, 'gerar'])->name('carros.gerar');
        Route::put('/carros/{carro}', [CarroController::class, 'update'])->name('carros.update');
        Route::delete('/carros/{carro}', [CarroController::class, 'destroy'])->name('carros.destroy');
    });

    // Encerrar sessão.
    Route::post('/logout', [
        LoginController::class,
        'logout'
    ])->name('logout');

});
