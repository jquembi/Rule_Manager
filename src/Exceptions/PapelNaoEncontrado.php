<?php

namespace RuleManager\Exceptions;

use InvalidArgumentException;

class PapelNaoEncontrado extends InvalidArgumentException
{
    public static function comSlug(string $slug): self
    {
        return new static("O papel `{$slug}` não existe.");
    }
}
