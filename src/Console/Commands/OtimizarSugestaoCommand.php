<?php

namespace RuleManager\Console\Commands;

use RuleManager\Services\PermissionOptimizerService;
use Illuminate\Console\Command;

class OtimizarSugestaoCommand extends Command
{
    protected $signature = 'rule-manager:otimizar
                            {--empresa= : ID da empresa a analisar (opcional, para instalações multi-empresa)}
                            {--json : Devolve o relatório em formato JSON}';

    protected $description = '[Premium] Analisa papéis e permissões e sugere otimizações (fusão de papéis, permissões não usadas, etc.)';

    public function handle(PermissionOptimizerService $otimizador): int
    {
        if (config('rule-manager.plano') !== 'premium') {
            $this->error('Este comando faz parte do módulo Premium. Atualize o plano em config/rule-manager.php ("plano" => "premium") para o utilizar.');

            return self::FAILURE;
        }

        $empresaId = $this->option('empresa') ? (int) $this->option('empresa') : null;

        $this->info('A analisar a matriz de papéis e permissões...');
        $relatorio = $otimizador->gerarRelatorioCompleto($empresaId);

        if ($this->option('json')) {
            $this->line(json_encode($relatorio, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->apresentar($relatorio);

        return self::SUCCESS;
    }

    protected function apresentar(array $relatorio): void
    {
        $this->newLine();
        $this->components->info('Relatório de Otimização de Permissões — gerado em '.$relatorio['gerado_em']);

        $this->secao('Sugestões de fusão de papéis', $relatorio['fusao_de_papeis'], 'recomendacao');
        $this->secao('Sugestões de agrupamento de permissões', $relatorio['agrupamento_de_permissoes'], 'recomendacao');
        $this->secao('Permissões concedidas e não utilizadas', $relatorio['permissoes_nao_utilizadas'], 'recomendacao');
        $this->secao('Papéis sem utilizadores atribuídos', $relatorio['papeis_sem_utilizadores'], 'recomendacao');
        $this->secao('Novos papéis sugeridos (padrão de acesso)', $relatorio['novos_papeis_sugeridos'], 'recomendacao');
    }

    protected function secao(string $titulo, array $itens, string $campo): void
    {
        $this->newLine();
        $this->line("<fg=cyan;options=bold>{$titulo}</> (".count($itens).')');

        if (empty($itens)) {
            $this->line('  Nenhuma sugestão encontrada. ✅');

            return;
        }

        foreach ($itens as $item) {
            $this->line('  • '.($item[$campo] ?? json_encode($item)));
        }
    }
}
