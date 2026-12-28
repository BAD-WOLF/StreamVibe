<?php

declare(strict_types=1);

namespace App\Tests\Sonar;

/**
 * Mostra no terminal (e no CI) o que a análise do SonarQube achou.
 *
 * NOTA (dez/2026): criado com o run-sonar.sh. Não há lista de erros perdoados:
 * qualquer coisa a corrigir deixa a execução vermelha.
 */
final class SonarSummary
{
    /**
     * @param string $answers as respostas da API do SonarQube, uma por linha: issues, hotspots e medidas
     *
     * @return int 1 quando há algo a corrigir
     */
    public function print(string $answers): int
    {
        [$issues, $hotspots, $measures] = array_map(
            static fn(string $answer): mixed => json_decode($answer, true, flags: JSON_THROW_ON_ERROR),
            explode("\n", trim($answers)),
        );

        foreach ($issues['issues'] as $issue) {
            $this->printLine($issue, $issue['rule']);
        }

        foreach ($hotspots['hotspots'] as $hotspot) {
            $this->printLine($hotspot, $hotspot['ruleKey']);
        }

        $total = $issues['paging']['total'] + $hotspots['paging']['total'];
        echo $total === 0 ? '✅ Nada a corrigir' : "❌ {$total} a corrigir", "\n\n";

        foreach ($measures['component']['measures'] as $measure) {
            printf("%-26s %s\n", $measure['metric'], $measure['value']);
        }

        return $total === 0 ? 0 : 1;
    }

    /**
     * @param array<string, mixed> $item
     * @param string               $rule
     *
     * @return void
     */
    private function printLine(array $item, string $rule): void
    {
        $path = explode(':', $item['component'], 2)[1] ?? $item['component'];
        $line = $item['line'] ?? 1;
        printf("%s:%d %s [%s]\n", $path, $line, $item['message'], $rule);

        // no CI, o erro aparece também na linha dele, na aba "Files changed" do PR
        if (getenv('GITHUB_ACTIONS') === 'true') {
            printf("::error file=%s,line=%d,title=%s::%s\n", $path, $line, $rule, $item['message']);
        }
    }
}
