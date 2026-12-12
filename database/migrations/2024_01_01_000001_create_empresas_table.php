<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('rule-manager.table_names');

        if (empty($tableNames)) {
            throw new \RuntimeException('Erro: a configuração rule-manager.table_names não foi publicada.');
        }

        Schema::create($tableNames['empresas'], function (Blueprint $table) use ($tableNames) {
            $table->id();
            $table->string('nome');
            $table->string('nome_comercial')->nullable();
            $table->string('nif', 20)->unique()->comment('Número de Identificação Fiscal (AGT - Angola)');
            $table->string('provincia')->nullable()->comment('Província de Angola onde a empresa está sedeada');
            $table->string('municipio')->nullable();
            $table->string('email')->nullable();
            $table->string('telefone', 30)->nullable();
            $table->unsignedBigInteger('empresa_mae_id')->nullable()
                ->comment('Referencia a empresa holding, para grupos económicos');
            $table->boolean('ativa')->default(true);
            $table->timestamps();

            $table->foreign('empresa_mae_id')
                ->references('id')->on($tableNames['empresas'])
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('rule-manager.table_names.empresas'));
    }
};
