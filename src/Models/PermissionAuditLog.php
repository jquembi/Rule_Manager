<?php

namespace RuleManager\Models;

use Illuminate\Database\Eloquent\Model;

class PermissionAuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
        'criado_em' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('rule-manager.table_names.permission_audit_logs', 'permission_audit_logs');
    }

    public static function registar(string $modelType, int|string $modelId, string $acao, array $dados = []): void
    {
        if (! config('rule-manager.auditoria.ativo', true)) {
            return;
        }

        static::create(array_merge([
            'model_type' => $modelType,
            config('rule-manager.column_names.model_morph_key', 'model_id') => $modelId,
            'acao' => $acao,
            'criado_em' => now(),
        ], $dados));
    }
}
