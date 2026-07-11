<?php

namespace RuleManager\Console\Commands;

use RuleManager\Models\Permission;
use Illuminate\Console\Command;

class CriarPermissaoCommand extends Command
{
    protected $signature = 'rule-manager:criar-permissao
                            {nome : Nome da permissão, ex: "Criar Faturas"}
                            {--modulo= : Módulo/agrupamento, ex: Financeiro}
                            {--guard=web}';

    protected $description = 'Cria uma nova permissão';

    public function handle(): int
    {
        $permissao = Permission::create([
            'nome' => $this->argument('nome'),
            'modulo' => $this->option('modulo'),
            'guard_name' => $this->option('guard'),
        ]);

        $this->info("Permissão \"{$permissao->nome}\" criada com sucesso (slug: {$permissao->slug}).");

        return self::SUCCESS;
    }
}
