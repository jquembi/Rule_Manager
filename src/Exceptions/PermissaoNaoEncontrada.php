<?php

namespace RuleManager\Exceptions;

use InvalidArgumentException;

class PermissaoNaoEncontrada extends InvalidArgumentException
{
    public static function comSlug(string $slug): self
    {
        return new static("A permissão `{$slug}` não existe.");
    }
}
