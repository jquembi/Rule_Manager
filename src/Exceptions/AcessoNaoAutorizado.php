<?php

namespace RuleManager\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class AcessoNaoAutorizado extends HttpException
{
    public static function paraPermissoes(array $permissoes): self
    {
        $lista = implode(', ', $permissoes);

        return new static(403, "Não tem autorização. É necessária uma das seguintes permissões: {$lista}");
    }

    public static function paraPapeis(array $papeis): self
    {
        $lista = implode(', ', $papeis);

        return new static(403, "Não tem autorização. É necessário um dos seguintes papéis: {$lista}");
    }
}
