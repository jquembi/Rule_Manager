<?php

namespace RuleManager\Services;

use RuleManager\Models\Permission;
use RuleManager\Models\Role;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Collection;

/**
 * Centraliza o carregamento (com cache) de papéis e permissões,
 * evitando N+1 queries a cada verificação de acesso.
 */
class PermissionRegistrar
{
    protected CacheRepository $cache;

    public function __construct(CacheRepository $cache)
    {
        $this->cache = $cache;
    }

    public function limparCache(): void
    {
        $chave = config('rule-manager.cache.chave');

        $this->cache->forget($chave);
        $this->cache->forget($chave.'.permissoes');
    }

    /**
     * Retorna todas as permissões, indexadas por papel, a partir da cache.
     */
    public function papeisComPermissoes(): Collection
    {
        if (! config('rule-manager.cache.ativo', true)) {
            return $this->carregar();
        }

        $ttl = config('rule-manager.cache.ttl_segundos', 3600);

        return $this->cache->remember(
            config('rule-manager.cache.chave'),
            $ttl,
            fn () => $this->carregar()
        );
    }

    protected function carregar(): Collection
    {
        return Role::query()->with('permissions')->get()->keyBy('id');
    }

    public function todasPermissoes(): Collection
    {
        $chave = config('rule-manager.cache.chave').'.permissoes';

        if (! config('rule-manager.cache.ativo', true)) {
            return Permission::all();
        }

        return $this->cache->remember(
            $chave,
            config('rule-manager.cache.ttl_segundos', 3600),
            fn () => Permission::all()
        );
    }
}
