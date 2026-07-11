<?php

namespace RuleManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Role extends Model
{
    protected $guarded = ['id'];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('rule-manager.table_names.roles', 'roles');
    }

    protected static function booted(): void
    {
        static::creating(function (Role $role) {
            if (empty($role->slug)) {
                $role->slug = Str::slug($role->nome, '.');
            }
            if (empty($role->guard_name)) {
                $role->guard_name = config('rule-manager.guard_padrao', 'web');
            }
        });

        static::saved(fn () => app('rule-manager.registrar')->limparCache());
        static::deleted(fn () => app('rule-manager.registrar')->limparCache());
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            config('rule-manager.table_names.role_has_permissions'),
            'role_id',
            'permission_id'
        );
    }

    public function empresa(): BelongsTo
    {
        $coluna = config('rule-manager.column_names.empresa_foreign_key', 'empresa_id');

        return $this->belongsTo(Empresa::class, $coluna);
    }

    public function darPermissao(string|Permission ...$permissoes): self
    {
        $ids = collect($permissoes)->map(function ($p) {
            return is_string($p) ? Permission::encontrarPorSlug($p, $this->guard_name)->id : $p->id;
        });

        $this->permissions()->syncWithoutDetaching($ids);
        app('rule-manager.registrar')->limparCache();

        return $this;
    }

    public function revogarPermissao(string|Permission $permissao): self
    {
        $id = is_string($permissao) ? Permission::encontrarPorSlug($permissao, $this->guard_name)->id : $permissao->id;
        $this->permissions()->detach($id);
        app('rule-manager.registrar')->limparCache();

        return $this;
    }

    public function temPermissao(string $slug): bool
    {
        return $this->permissions->contains('slug', $slug);
    }

    public static function encontrarPorSlug(string $slug, ?string $guardName = null, ?int $empresaId = null): self
    {
        $guardName = $guardName ?: config('rule-manager.guard_padrao', 'web');
        $colunaEmpresa = config('rule-manager.column_names.empresa_foreign_key', 'empresa_id');

        $papel = static::query()
            ->where('slug', $slug)
            ->where('guard_name', $guardName)
            ->where($colunaEmpresa, $empresaId)
            ->first();

        if (! $papel) {
            throw \RuleManager\Exceptions\PapelNaoEncontrado::comSlug($slug);
        }

        return $papel;
    }
}
