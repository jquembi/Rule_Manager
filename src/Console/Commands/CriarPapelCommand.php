<?php

namespace RuleManager\Console\Commands;

use RuleManager\Models\Role;
use Illuminate\Console\Command;

class CriarPapelCommand extends Command
{
    protected $signature = 'rule-manager:criar-papel
                            {nome : Nome do papel, ex: "Gestor Financeiro"}
                            {--guard=web}
                            {--empresa= : ID da empresa (deixe vazio para papel global)}';

    protected $description = 'Cria um novo papel (role)';

    public function handle(): int
    {
        $colunaEmpresa = config('rule-manager.column_names.empresa_foreign_key');

        $papel = Role::create([
            'nome' => $this->argument('nome'),
            'guard_name' => $this->option('guard'),
            $colunaEmpresa => $this->option('empresa'),
        ]);

        $this->info("Papel \"{$papel->nome}\" criado com sucesso (slug: {$papel->slug}).");

        return self::SUCCESS;
    }
}
