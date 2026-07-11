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

        Schema::create($tableNames['permission_audit_logs'], function (Blueprint $table) use ($tableNames, $columnNames) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger($columnNames['model_morph_key']);
            $table->string('acao', 40)
                ->comment('atribuida, revogada, verificada_sucesso, verificada_negada');
            $table->string('permissao_slug')->nullable();
            $table->string('papel_slug')->nullable();
            $table->unsignedBigInteger($columnNames['empresa_foreign_key'])->nullable();
            $table->json('meta')->nullable()->comment('contexto extra: rota, IP, etc.');
            $table->timestamp('criado_em')->useCurrent();

            $table->index([$columnNames['model_morph_key'], 'model_type'], 'audit_model_index');
            $table->index('permissao_slug');
            $table->index('criado_em');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('rule-manager.table_names.permission_audit_logs'));
    }
};
