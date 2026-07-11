<?php

namespace RuleManager\Traits;

use RuleManager\Models\Permission;
use RuleManager\Models\PermissionAuditLog;
use RuleManager\Models\Role;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;

trait HasRoles
{
    public function roles(): MorphToMany
    {
        $colunaModel = config('rule-manager.column_names.model_morph_key', 'model_id');

        return $this->morphToMany(
            Role::class,
            'model',
            config('rule-manager.table_names.model_has_roles'),
            $colunaModel,
            'role_id'
        );
    }

    public function permissoesDiretas(): MorphToMany
    {
        $colunaModel = config('rule-manager.column_names.model_morph_key', 'model_id');

        return $this->morphToMany(
            Permission::class,
            'model',
            config('rule-manager.table_names.model_has_permissions'),
            $colunaModel,
            'permission_id'
        );
    }

    /**
     * Atribui um ou mais papéis ao utilizador.
     */
    public function atribuirPapel(string|Role ...$papeis): static
    {
        $modelos = collect($papeis)->map(
            fn ($p) => is_string($p) ? Role::encontrarPorSlug($p) : $p
        );

        $this->roles()->syncWithoutDetaching($modelos->pluck('id'));

        foreach ($modelos as $papel) {
            PermissionAuditLog::registar(static::class, $this->getKey(), 'atribuida', [
                'papel_slug' => $papel->slug,
            ]);
        }

        return $this;
    }

    public function removerPapel(string|Role $papel): static
    {
        $papel = is_string($papel) ? Role::encontrarPorSlug($papel) : $papel;
        $this->roles()->detach($papel->id);

        PermissionAuditLog::registar(static::class, $this->getKey(), 'revogada', [
            'papel_slug' => $papel->slug,
        ]);

        return $this;
    }

    public function temPapel(string|array $papeis): bool
    {
        $papeis = (array) $papeis;

        return $this->roles->whereIn('slug', $papeis)->isNotEmpty();
    }

    /**
     * Concede uma permissão diretamente ao utilizador, sem passar por um papel.
     * Útil para pequenos negócios com poucos utilizadores e exceções pontuais.
     */
    public function darPermissaoDireta(string|Permission $permissao): static
    {
        $permissao = is_string($permissao) ? Permission::encontrarPorSlug($permissao) : $permissao;
        $this->permissoesDiretas()->syncWithoutDetaching([$permissao->id]);

        PermissionAuditLog::registar(static::class, $this->getKey(), 'atribuida', [
            'permissao_slug' => $permissao->slug,
        ]);

        return $this;
    }

    /**
     * Verifica se o utilizador tem a permissão, via papel OU diretamente.
     * Regista o resultado para alimentar o motor de otimização (plano premium).
     */
    public function temPermissao(string $slug): bool
    {
        $tem = $this->permissoesViaPapeis()->contains('slug', $slug)
            || $this->permissoesDiretas->contains('slug', $slug);

        PermissionAuditLog::registar(static::class, $this->getKey(), $tem ? 'verificada_sucesso' : 'verificada_negada', [
            'permissao_slug' => $slug,
        ]);

        return $tem;
    }

    public function temQualquerPermissao(array $slugs): bool
    {
        foreach ($slugs as $slug) {
            if ($this->temPermissao($slug)) {
                return true;
            }
        }

        return false;
    }

    public function todasAsPermissoes(): Collection
    {
        return $this->permissoesViaPapeis()->merge($this->permissoesDiretas)->unique('id');
    }

    protected function permissoesViaPapeis(): Collection
    {
        return $this->roles->loadMissing('permissions')->flatMap->permissions;
    }
}
