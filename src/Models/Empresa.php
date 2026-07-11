<?php

namespace RuleManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Empresa extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'ativa' => 'boolean',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('rule-manager.table_names.empresas', 'empresas');
    }

    public function empresaMae(): BelongsTo
    {
        return $this->belongsTo(self::class, 'empresa_mae_id');
    }

    public function filiais(): HasMany
    {
        return $this->hasMany(self::class, 'empresa_mae_id');
    }

    public function roles(): HasMany
    {
        $coluna = config('rule-manager.column_names.empresa_foreign_key', 'empresa_id');

        return $this->hasMany(Role::class, $coluna);
    }

    /**
     * Valida o formato do NIF angolano.
     *
     * Aceita os formatos mais comuns emitidos pela AGT:
     *  - Pessoa coletiva: 10 dígitos (ex: 5417123456)
     *  - Pessoa singular com nº de identificação civil: dígitos + letra
     *
     * Nota: esta validação verifica apenas o FORMATO, não confirma
     * a existência do contribuinte junto da AGT (isso exigiria integração externa).
     */
    public static function nifEhValido(string $nif): bool
    {
        $nif = strtoupper(trim($nif));

        // Pessoa coletiva: 10 dígitos
        if (preg_match('/^\d{10}$/', $nif)) {
            return true;
        }

        // Formato com letra de documento de identificação (ex: 003456789LA042)
        if (preg_match('/^\d{9}[A-Z]{2}\d{3}$/', $nif)) {
            return true;
        }

        return false;
    }
}
