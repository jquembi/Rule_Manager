<?php

namespace RuleManager\Tests;

use RuleManager\Services\PermissionOptimizerService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class PermissionOptimizerServiceTest extends TestCase
{
    /**
     * Testa diretamente o método protegido similaridadeJaccard() via Reflection,
     * sem precisar de uma app Laravel completa (ver testbench para testes de integração).
     */
    public function test_similaridade_jaccard_conjuntos_identicos(): void
    {
        $resultado = $this->chamarJaccard([1, 2, 3], [1, 2, 3]);
        $this->assertEquals(1.0, $resultado);
    }

    public function test_similaridade_jaccard_conjuntos_totalmente_diferentes(): void
    {
        $resultado = $this->chamarJaccard([1, 2, 3], [4, 5, 6]);
        $this->assertEquals(0.0, $resultado);
    }

    public function test_similaridade_jaccard_sobreposicao_parcial(): void
    {
        // Interseção = {2,3} (2) / União = {1,2,3,4} (4) = 0.5
        $resultado = $this->chamarJaccard([1, 2, 3], [2, 3, 4]);
        $this->assertEquals(0.5, $resultado);
    }

    public function test_similaridade_jaccard_conjuntos_vazios(): void
    {
        $this->assertEquals(0.0, $this->chamarJaccard([], []));
    }

    public function test_similaridade_jaccard_remove_valores_duplicados(): void
    {
        $this->assertEquals(0.5, $this->chamarJaccard([1, 1, 2], [2, 3, 3]));
    }

    protected function chamarJaccard(array $a, array $b): float
    {
        $servico = new class extends PermissionOptimizerService {
            public function __construct() {} // evita resolução de config() fora do Laravel
        };

        $reflexao = new ReflectionClass($servico);
        $metodo = $reflexao->getMethod('similaridadeJaccard');
        $metodo->setAccessible(true);

        return $metodo->invoke($servico, $a, $b);
    }
}
