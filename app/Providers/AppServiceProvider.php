<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // As telas não carregam o Tailwind: a paginação usa um template próprio,
        // estilizado no layout, com setas de navegação entre as páginas.
        Paginator::defaultView('partials.paginacao');
        Paginator::defaultSimpleView('partials.paginacao');
    }
}
