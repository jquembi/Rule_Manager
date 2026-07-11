<?php

namespace RuleManager\Console\Commands;

use RuleManager\Models\Permission;
use RuleManager\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InstalarPadraoCommand extends Command
{
    protected $signature = 'rule-manager:instalar-padrao
                            {--empresa= : ID da empresa (opcional)}';

    protected $description = 'Instala um conjunto inicial de papéis e permissões típico de uma PME angolana (Financeiro, RH, Vendas, Administração)';

    protected array $modulos = [
        'Financeiro' => ['ver', 'criar', 'editar', 'eliminar', 'exportar'],
        'RH' => ['ver', 'criar', 'editar', 'eliminar'],
        'Vendas' => ['ver', 'criar', 'editar', 'eliminar'],
        'Stock' => ['ver', 'criar', 'editar', 'eliminar'],
        'Utilizadores' => ['ver', 'criar', 'editar', 'eliminar'],
        'Configuracoes' => ['ver', 'editar'],
    ];

    protected array $papeis = [
        'Administrador' => '*',
        'Gestor Financeiro' => ['Financeiro.*'],
        'Gestor de RH' => ['RH.*'],
        'Vendedor' => ['Vendas.ver', 'Vendas.criar', 'Stock.ver'],
        'Rececionista' => ['Vendas.ver', 'Vendas.criar'],
    ];

    public function handle(): int
    {
        $this->info('A instalar permissões e papéis padrão...');

        DB::transaction(function () {
            $todas = collect();

            foreach ($this->modulos as $modulo => $acoes) {
                foreach ($acoes as $acao) {
                    $permissao = Permission::firstOrCreate(
                        ['slug' => strtolower($modulo).'.'.$acao, 'guard_name' => 'web'],
                        ['nome' => "{$modulo} - ".ucfirst($acao), 'modulo' => $modulo]
                    );
                    $todas->push($permissao);
                }
            }

            $colunaEmpresa = config('rule-manager.column_names.empresa_foreign_key');

            foreach ($this->papeis as $nomePapel => $regras) {
                $papel = Role::firstOrCreate(
                    ['slug' => \Illuminate\Support\Str::slug($nomePapel, '.'), 'guard_name' => 'web', $colunaEmpresa => $this->option('empresa')],
                    ['nome' => $nomePapel]
                );

                if ($regras === '*') {
                    $papel->permissions()->syncWithoutDetaching($todas->pluck('id'));

                    continue;
                }

                $selecionadas = $todas->filter(function (Permission $permissao) use ($regras) {
                    foreach ($regras as $regra) {
                        if (str_ends_with($regra, '.*')) {
                            $moduloRegra = strtolower(rtrim($regra, '.*'));
                            if (str_starts_with($permissao->slug, $moduloRegra.'.')) {
                                return true;
                            }
                        } elseif ($permissao->slug === $regra) {
                            return true;
                        }
                    }

                    return false;
                });

                $papel->permissions()->syncWithoutDetaching($selecionadas->pluck('id'));
            }
        });

        $this->info('Concluído: papéis e permissões padrão instalados com sucesso.');
        $this->line('Papéis criados: '.implode(', ', array_keys($this->papeis)));

        return self::SUCCESS;
    }
}
