<?php

namespace RuleManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Permission extends Model
{
    protected $guarded = ['id'];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = config('rule-manager.table_names.permissions', 'permissions');
    }

    protected static function booted(): void
    {
        static::creating(function (Permission $permission) {
            if (empty($permission->slug)) {
                $permission->slug = Str::slug($permission->nome, '.');
            }
            if (empty($permission->guard_name)) {
                $permission->guard_name = config('rule-manager.guard_padrao', 'web');
            }
        });

        static::saved(fn () => app('rule-manager.registrar')->limparCache());
        static::deleted(fn () => app('rule-manager.registrar')->limparCache());
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            config('rule-manager.table_names.role_has_permissions'),
            'permission_id',
            'role_id'
        );
    }

    public static function encontrarPorSlug(string $slug, ?string $guardName = null): self
    {
        $guardName = $guardName ?: config('rule-manager.guard_padrao', 'web');

        $permissao = static::query()
            ->where('slug', $slug)
            ->where('guard_name', $guardName)
            ->first();

        if (! $permissao) {
            throw \RuleManager\Exceptions\PermissaoNaoEncontrada::comSlug($slug);
        }

        return $permissao;
    }
}
