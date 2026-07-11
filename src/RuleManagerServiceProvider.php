<?php

namespace RuleManager;

use RuleManager\Console\Commands\CriarPapelCommand;
use RuleManager\Console\Commands\CriarPermissaoCommand;
use RuleManager\Console\Commands\InstalarPadraoCommand;
use RuleManager\Console\Commands\OtimizarSugestaoCommand;
use RuleManager\Services\PermissionOptimizerService;
use RuleManager\Services\PermissionRegistrar;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class RuleManagerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/rule-manager.php', 'rule-manager');

        $this->app->singleton('rule-manager.registrar', function ($app) {
            return new PermissionRegistrar($app['cache']->store(config('rule-manager.cache.store')));
        });

        $this->app->singleton(PermissionOptimizerService::class);
    }

    public function boot(): void
    {
        $this->carregarMigracoes();
        $this->registarMiddlewares();
        $this->registarDiretivasBlade();

        if ($this->app->runningInConsole()) {
            $this->registarComandos();
            $this->registarPublicacoes();
        }
    }

    protected function carregarMigracoes(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function registarMiddlewares(): void
    {
        /** @var \Illuminate\Routing\Router $router */
        $router = $this->app['router'];

        $router->aliasMiddleware('permissao', \RuleManager\Middleware\PermissionMiddleware::class);
        $router->aliasMiddleware('papel', \RuleManager\Middleware\RoleMiddleware::class);
    }

    protected function registarDiretivasBlade(): void
    {
        Blade::if('temPermissao', function (string $permissao) {
            return auth()->check() && auth()->user()->temPermissao($permissao);
        });

        Blade::if('temPapel', function (string $papel) {
            return auth()->check() && auth()->user()->temPapel($papel);
        });
    }

    protected function registarComandos(): void
    {
        $this->commands([
            CriarPapelCommand::class,
            CriarPermissaoCommand::class,
            InstalarPadraoCommand::class,
            OtimizarSugestaoCommand::class,
        ]);
    }

    protected function registarPublicacoes(): void
    {
        $this->publishes([
            __DIR__.'/../config/rule-manager.php' => config_path('rule-manager.php'),
        ], 'rule-manager-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'rule-manager-migrations');
    }
}
