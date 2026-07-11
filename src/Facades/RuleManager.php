<?php

namespace RuleManager\Facades;

use RuleManager\Services\PermissionOptimizerService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static array gerarRelatorioCompleto(?int $empresaId = null)
 * @method static array sugerirFusaoDePapeis(?int $empresaId = null)
 * @method static array sugerirAgrupamentoDePermissoes(?int $empresaId = null)
 * @method static array detectarPermissoesNaoUtilizadas(?int $empresaId = null)
 * @method static array detectarPapeisOrfaos(?int $empresaId = null)
 * @method static array sugerirNovosPapeisPorPadraoDeAcesso(?int $empresaId = null, ?string $modeloUtilizador = null)
 *
 * @see PermissionOptimizerService
 */
class RuleManager extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PermissionOptimizerService::class;
    }
}
