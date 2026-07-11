<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('rule-manager.table_names');
        $columnNames = config('rule-manager.column_names');

        if (empty($tableNames)) {
            throw new \RuntimeException('Erro: a configuração rule-manager.table_names não foi publicada.');
        }

        // ---------------------------------------------------------------
        // permissions
        // ---------------------------------------------------------------
        Schema::create($tableNames['permissions'], function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('slug')->comment('ex: faturas.criar, utilizadores.editar');
            $table->string('modulo')->nullable()->comment('agrupamento lógico, ex: Financeiro, RH, Vendas');
            $table->string('descricao')->nullable();
            $table->string('guard_name');
            $table->timestamps();

            $table->unique(['slug', 'guard_name']);
        });

        // ---------------------------------------------------------------
        // roles
        // ---------------------------------------------------------------
        Schema::create($tableNames['roles'], function (Blueprint $table) use ($tableNames, $columnNames) {
            $table->id();
            $table->string('nome');
            $table->string('slug');
            $table->string('descricao')->nullable();
            $table->string('guard_name');
            $table->unsignedBigInteger($columnNames['empresa_foreign_key'])->nullable()
                ->comment('Nulo = papel global; preenchido = papel específico de uma empresa/filial');
            $table->unsignedBigInteger('nivel_hierarquico')->default(0)
                ->comment('Usado para hierarquia de cargos (0 = mais alto)');
            $table->timestamps();

            $table->unique(['slug', 'guard_name', $columnNames['empresa_foreign_key']], 'roles_slug_guard_empresa_unique');

            $table->foreign($columnNames['empresa_foreign_key'])
                ->references('id')->on($tableNames['empresas'])
                ->cascadeOnDelete();
        });

        // ---------------------------------------------------------------
        // role_has_permissions
        // ---------------------------------------------------------------
        Schema::create($tableNames['role_has_permissions'], function (Blueprint $table) use ($tableNames) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');

            $table->foreign('permission_id')
                ->references('id')->on($tableNames['permissions'])
                ->cascadeOnDelete();

            $table->foreign('role_id')
                ->references('id')->on($tableNames['roles'])
                ->cascadeOnDelete();

            $table->primary(['permission_id', 'role_id']);
        });

        // ---------------------------------------------------------------
        // model_has_roles (polimórfico: qualquer model, ex: User)
        // ---------------------------------------------------------------
        Schema::create($tableNames['model_has_roles'], function (Blueprint $table) use ($tableNames, $columnNames) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);

            $table->foreign('role_id')
                ->references('id')->on($tableNames['roles'])
                ->cascadeOnDelete();

            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_roles_model_id_model_type_index');

            $table->primary(
                ['role_id', $columnNames['model_morph_key'], 'model_type'],
                'model_has_roles_role_model_type_primary'
            );
        });

        // ---------------------------------------------------------------
        // model_has_permissions (permissões diretas, sem papel)
        // ---------------------------------------------------------------
        Schema::create($tableNames['model_has_permissions'], function (Blueprint $table) use ($tableNames, $columnNames) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);

            $table->foreign('permission_id')
                ->references('id')->on($tableNames['permissions'])
                ->cascadeOnDelete();

            $table->index([$columnNames['model_morph_key'], 'model_type'], 'model_has_permissions_model_id_model_type_index');

            $table->primary(
                ['permission_id', $columnNames['model_morph_key'], 'model_type'],
                'model_has_permissions_permission_model_type_primary'
            );
        });
    }

    public function down(): void
    {
        $tableNames = config('rule-manager.table_names');

        Schema::dropIfExists($tableNames['model_has_permissions']);
        Schema::dropIfExists($tableNames['model_has_roles']);
        Schema::dropIfExists($tableNames['role_has_permissions']);
        Schema::dropIfExists($tableNames['roles']);
        Schema::dropIfExists($tableNames['permissions']);
    }
};
