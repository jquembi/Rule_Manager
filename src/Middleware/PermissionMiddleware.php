<?php

namespace RuleManager\Middleware;

use RuleManager\Exceptions\AcessoNaoAutorizado;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermissionMiddleware
{
    /**
     * Uso na rota: ->middleware('permissao:faturas.criar')
     * Ou múltiplas (basta uma bater): ->middleware('permissao:faturas.criar|faturas.editar')
     */
    public function handle(Request $request, Closure $next, string $permissoes): Response
    {
        $utilizador = $request->user();

        if (! $utilizador) {
            throw AcessoNaoAutorizado::paraPermissoes(explode('|', $permissoes));
        }

        $listaPermissoes = explode('|', $permissoes);

        if (! $utilizador->temQualquerPermissao($listaPermissoes)) {
            throw AcessoNaoAutorizado::paraPermissoes($listaPermissoes);
        }

        return $next($request);
    }
}
