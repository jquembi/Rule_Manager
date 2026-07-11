<?php

namespace RuleManager\Middleware;

use RuleManager\Exceptions\AcessoNaoAutorizado;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Uso na rota: ->middleware('papel:administrador')
     * Ou múltiplos (basta um bater): ->middleware('papel:administrador|gestor-rh')
     */
    public function handle(Request $request, Closure $next, string $papeis): Response
    {
        $utilizador = $request->user();
        $listaPapeis = explode('|', $papeis);

        if (! $utilizador || ! $utilizador->temPapel($listaPapeis)) {
            throw AcessoNaoAutorizado::paraPapeis($listaPapeis);
        }

        return $next($request);
    }
}
