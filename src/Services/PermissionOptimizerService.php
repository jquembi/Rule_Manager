<?php

namespace RuleManager\Services;

use RuleManager\Models\PermissionAuditLog;
use RuleManager\Models\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PermissionOptimizerService
 * ---------------------------------------------------------------
 * Módulo corporativo/premium.
 *
 * Analisa a matriz papel x permissão e o histórico de auditoria para
 * sugerir otimizações concretas de RBAC:
 *
 *   1. Fusão de papéis muito semelhantes (similaridade de Jaccard)
 *   2. Agrupamento de permissões que aparecem sempre juntas
 *   3. Permissões concedidas mas nunca efetivamente usadas (least privilege)
 *   4. Papéis "órfãos" (sem nenhum utilizador atribuído)
 *   5. Sugestão de novos papéis a partir do padrão real de acesso dos
 *      utilizadores (clustering simples por assinatura de permissões)
 *
 * Não depende de nenhuma biblioteca externa de ML — usa heurísticas
 * determinísticas (Jaccard, contagem de co-ocorrência, agrupamento por
 * assinatura) suficientes para o volume de dados típico de uma PME ou
 * de um grupo corporativo de médio porte em Angola.
 */
class PermissionOptimizerService
{
    protected float $limiarSimilaridadePapeis;
    protected float $limiarCoocorrenciaPermissoes;
    protected int $diasInatividade;
    protected int $minimoUtilizadoresParaCluster;

    public function __construct()
    {
        $this->limiarSimilaridadePapeis = (float) config('rule-manager.otimizacao.limiar_similaridade_papeis', 0.8);
        $this->limiarCoocorrenciaPermissoes = (float) config('rule-manager.otimizacao.limiar_coocorrencia_permissoes', 0.9);
        $this->diasInatividade = (int) config('rule-manager.otimizacao.dias_inatividade_permissao', 90);
        $this->minimoUtilizadoresParaCluster = (int) config('rule-manager.otimizacao.minimo_utilizadores_para_cluster', 3);
    }

    /**
     * Executa toda a análise e devolve um relatório único e pronto a apresentar.
     */
    public function gerarRelatorioCompleto(?int $empresaId = null): array
    {
        return [
            'gerado_em' => Carbon::now()->toIso8601String(),
            'fusao_de_papeis' => $this->sugerirFusaoDePapeis($empresaId),
            'agrupamento_de_permissoes' => $this->sugerirAgrupamentoDePermissoes($empresaId),
            'permissoes_nao_utilizadas' => $this->detectarPermissoesNaoUtilizadas($empresaId),
            'papeis_sem_utilizadores' => $this->detectarPapeisOrfaos($empresaId),
            'novos_papeis_sugeridos' => $this->sugerirNovosPapeisPorPadraoDeAcesso($empresaId),
        ];
    }

    /**
     * 1) SUGESTÃO DE FUSÃO DE PAPÉIS
     * ---------------------------------------------------------------
     * Compara todos os pares de papéis (mesma guarda) através do
     * índice de Jaccard entre os conjuntos de permissões:
     *
     *      J(A, B) = |A ∩ B| / |A ∪ B|
     *
     * Papéis com J acima do limiar configurado (padrão 0.80) são
     * fortes candidatos a fusão, pois concedem quase os mesmos acessos
     * — manter os dois só aumenta o esforço de manutenção e o risco
     * de inconsistência.
     */
    public function sugerirFusaoDePapeis(?int $empresaId = null): array
    {
        $papeis = $this->carregarPapeis($empresaId);
        $sugestoes = [];

        foreach ($papeis as $i => $papelA) {
            $conjuntoA = $papelA->permissions->pluck('id')->all();

            if (empty($conjuntoA)) {
                continue;
            }

            foreach ($papeis->slice($i + 1) as $papelB) {
                if ($papelA->guard_name !== $papelB->guard_name) {
                    continue;
                }

                $conjuntoB = $papelB->permissions->pluck('id')->all();

                if (empty($conjuntoB)) {
                    continue;
                }

                $similaridade = $this->similaridadeJaccard($conjuntoA, $conjuntoB);

                if ($similaridade >= $this->limiarSimilaridadePapeis) {
                    $sugestoes[] = [
                        'papel_a' => $papelA->slug,
                        'papel_b' => $papelB->slug,
                        'similaridade' => round($similaridade, 2),
                        'recomendacao' => sprintf(
                            'Os papéis "%s" e "%s" partilham %d%% das permissões. Considere fundi-los num único papel.',
                            $papelA->nome,
                            $papelB->nome,
                            round($similaridade * 100)
                        ),
                    ];
                }
            }
        }

        return collect($sugestoes)->sortByDesc('similaridade')->values()->all();
    }

    /**
     * 2) AGRUPAMENTO DE PERMISSÕES
     * ---------------------------------------------------------------
     * Constrói a matriz de co-ocorrência: para cada par de permissões,
     * calcula em quantos papéis elas aparecem sempre juntas em relação
     * ao total de papéis onde pelo menos uma delas aparece. Pares com
     * co-ocorrência muito alta (padrão 0.90) são candidatos a serem
     * tratados como um único "grupo de permissão" (ex: 'faturas.ver' e
     * 'faturas.exportar' quase sempre andam juntas).
     */
    public function sugerirAgrupamentoDePermissoes(?int $empresaId = null): array
    {
        $papeis = $this->carregarPapeis($empresaId);

        $mapaPermissoesPorPapel = $papeis
            ->map(fn (Role $papel) => $papel->permissions->pluck('slug')->all())
            ->filter(fn ($lista) => count($lista) > 1)
            ->values();

        $contagemPares = [];
        $contagemIndividual = [];

        foreach ($mapaPermissoesPorPapel as $permissoesDoPapel) {
            foreach ($permissoesDoPapel as $slug) {
                $contagemIndividual[$slug] = ($contagemIndividual[$slug] ?? 0) + 1;
            }

            sort($permissoesDoPapel);
            $n = count($permissoesDoPapel);

            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $chave = $permissoesDoPapel[$i].'|'.$permissoesDoPapel[$j];
                    $contagemPares[$chave] = ($contagemPares[$chave] ?? 0) + 1;
                }
            }
        }

        $sugestoes = [];

        foreach ($contagemPares as $chave => $vezesJuntas) {
            [$permA, $permB] = explode('|', $chave);

            $vezesA = $contagemIndividual[$permA] ?? 0;
            $vezesB = $contagemIndividual[$permB] ?? 0;
            $uniao = $vezesA + $vezesB - $vezesJuntas;

            if ($uniao === 0) {
                continue;
            }

            $coocorrencia = $vezesJuntas / $uniao;

            if ($coocorrencia >= $this->limiarCoocorrenciaPermissoes && $vezesJuntas >= 2) {
                $sugestoes[] = [
                    'permissao_a' => $permA,
                    'permissao_b' => $permB,
                    'coocorrencia' => round($coocorrencia, 2),
                    'papeis_analisados' => $vezesJuntas,
                    'recomendacao' => "As permissões \"{$permA}\" e \"{$permB}\" aparecem quase sempre juntas. Considere agrupá-las num único grupo de permissão para simplificar a gestão.",
                ];
            }
        }

        return collect($sugestoes)->sortByDesc('coocorrencia')->values()->all();
    }

    /**
     * 3) PERMISSÕES CONCEDIDAS MAS NÃO USADAS (princípio do menor privilégio)
     * ---------------------------------------------------------------
     * Cruza o que está atribuído (roles/permissões) com o log de auditoria.
     * Se uma permissão nunca foi verificada com sucesso ('verificada_sucesso')
     * nos últimos N dias para um dado utilizador, é sinalizada como possível
     * excesso de privilégio — boa prática de segurança corporativa.
     */
    public function detectarPermissoesNaoUtilizadas(?int $empresaId = null): array
    {
        $limite = Carbon::now()->subDays($this->diasInatividade);

        $slugsUsados = PermissionAuditLog::query()
            ->where('acao', 'verificada_sucesso')
            ->where('criado_em', '>=', $limite)
            ->distinct()
            ->pluck('permissao_slug')
            ->filter()
            ->all();

        $papeis = $this->carregarPapeis($empresaId);
        $achados = [];

        foreach ($papeis as $papel) {
            foreach ($papel->permissions as $permissao) {
                if (! in_array($permissao->slug, $slugsUsados, true)) {
                    $achados[] = [
                        'papel' => $papel->slug,
                        'permissao' => $permissao->slug,
                        'recomendacao' => "A permissão \"{$permissao->slug}\" do papel \"{$papel->nome}\" não foi utilizada nos últimos {$this->diasInatividade} dias. Avalie a sua revogação.",
                    ];
                }
            }
        }

        return $achados;
    }

    /**
     * 4) PAPÉIS ÓRFÃOS (sem nenhum utilizador atribuído)
     */
    public function detectarPapeisOrfaos(?int $empresaId = null): array
    {
        $tabelaModelHasRoles = config('rule-manager.table_names.model_has_roles');
        $tabelaPapeis = (new Role())->getTable();
        $chavePapel = (new Role())->getKeyName();
        $colunaEmpresa = config('rule-manager.column_names.empresa_foreign_key');

        $query = Role::query()
            ->leftJoin(
                $tabelaModelHasRoles,
                "{$tabelaModelHasRoles}.role_id",
                '=',
                "{$tabelaPapeis}.{$chavePapel}"
            )
            ->whereNull("{$tabelaModelHasRoles}.role_id")
            ->select("{$tabelaPapeis}.*");

        if ($empresaId !== null) {
            $query->where("{$tabelaPapeis}.{$colunaEmpresa}", $empresaId);
        }

        return $query->get()->map(fn (Role $papel) => [
            'papel' => $papel->slug,
            'recomendacao' => "O papel \"{$papel->nome}\" não está atribuído a nenhum utilizador. Considere removê-lo ou verificar se ainda é necessário.",
        ])->all();
    }

    /**
     * 5) SUGESTÃO DE NOVOS PAPÉIS A PARTIR DO PADRÃO REAL DE ACESSO
     * ---------------------------------------------------------------
     * Agrupa utilizadores pela "assinatura" das suas permissões efetivas
     * (via papéis + diretas). Quando um grupo de pelo menos N utilizadores
     * partilha um conjunto de permissões idêntico (ou muito semelhante,
     * Jaccard >= limiar) SEM que exista hoje um único papel que cubra
     * exatamente esse conjunto, sugerimos a criação de um novo papel
     * consolidado — típico em empresas que cresceram atribuindo
     * permissões avulsas em vez de papéis bem definidos.
     *
     * @param class-string $modeloUtilizador Ex: App\Models\User::class
     */
    public function sugerirNovosPapeisPorPadraoDeAcesso(?int $empresaId = null, ?string $modeloUtilizador = null): array
    {
        $modeloUtilizador ??= config('auth.providers.users.model', 'App\\Models\\User');

        if (! class_exists($modeloUtilizador)) {
            return [];
        }

        $tabelaModelHasRoles = config('rule-manager.table_names.model_has_roles');
        $tabelaModelHasPermissions = config('rule-manager.table_names.model_has_permissions');
        $tabelaRoleHasPermissions = config('rule-manager.table_names.role_has_permissions');
        $colunaModel = config('rule-manager.column_names.model_morph_key');

        $utilizadores = $modeloUtilizador::query()->get();
        $assinaturas = collect();

        foreach ($utilizadores as $utilizador) {
            $idsViaPapeis = DB::table($tabelaModelHasRoles)
                ->join($tabelaRoleHasPermissions, "{$tabelaRoleHasPermissions}.role_id", '=', "{$tabelaModelHasRoles}.role_id")
                ->where("{$tabelaModelHasRoles}.{$colunaModel}", $utilizador->getKey())
                ->where("{$tabelaModelHasRoles}.model_type", $modeloUtilizador)
                ->pluck("{$tabelaRoleHasPermissions}.permission_id");

            $idsDiretas = DB::table($tabelaModelHasPermissions)
                ->where("{$colunaModel}", $utilizador->getKey())
                ->where('model_type', $modeloUtilizador)
                ->pluck('permission_id');

            $conjunto = $idsViaPapeis->merge($idsDiretas)->unique()->sort()->values();

            if ($conjunto->isEmpty()) {
                continue;
            }

            $chave = $conjunto->implode(',');

            if (! $assinaturas->has($chave)) {
                $assinaturas->put($chave, ['permissoes' => $conjunto, 'utilizadores' => collect()]);
            }

            $assinaturas[$chave]['utilizadores']->push($utilizador->getKey());
        }

        $papeisExistentes = $this->carregarPapeis($empresaId)
            ->map(fn (Role $p) => $p->permissions->pluck('id')->sort()->values()->implode(','))
            ->all();

        $sugestoes = [];

        foreach ($assinaturas as $grupo) {
            if ($grupo['utilizadores']->count() < $this->minimoUtilizadoresParaCluster) {
                continue;
            }

            $chaveGrupo = $grupo['permissoes']->implode(',');

            if (in_array($chaveGrupo, $papeisExistentes, true)) {
                continue; // já existe um papel que cobre exatamente este conjunto
            }

            $sugestoes[] = [
                'utilizadores_no_grupo' => $grupo['utilizadores']->count(),
                'permissoes_ids' => $grupo['permissoes']->all(),
                'recomendacao' => sprintf(
                    '%d utilizadores partilham exatamente o mesmo conjunto de %d permissões, mas não existe um papel único que os cubra. Considere criar um novo papel consolidado.',
                    $grupo['utilizadores']->count(),
                    $grupo['permissoes']->count()
                ),
            ];
        }

        return $sugestoes;
    }

    /**
     * Índice de Jaccard entre dois conjuntos: |A∩B| / |A∪B|
     */
    protected function similaridadeJaccard(array $a, array $b): float
    {
        $conjA = array_unique($a);
        $conjB = array_unique($b);

        $intersecao = count(array_intersect($conjA, $conjB));
        $uniao = count(array_unique(array_merge($conjA, $conjB)));

        return $uniao === 0 ? 0.0 : $intersecao / $uniao;
    }

    protected function carregarPapeis(?int $empresaId = null): Collection
    {
        $colunaEmpresa = config('rule-manager.column_names.empresa_foreign_key');

        $query = Role::query()->with('permissions');

        if ($empresaId !== null) {
            $query->where($colunaEmpresa, $empresaId);
        }

        return $query->get();
    }
}
