<?php

declare(strict_types=1);

namespace App\Tests\Sonar;

use DOMDocument;

/**
 * Prepara os relatórios que o SonarQube não lê do jeito que saem das ferramentas:
 *
 * - os JUnit das três suítes (reports/junit), porque ele só aceita um arquivo;
 * - os erros do PHP_CodeSniffer, no formato genérico dele. Os do PHPStan e do
 *   Psalm ele já conhece.
 *
 * NOTA (dez/2026): criado com o run-sonar.sh. O CI usa o mesmo.
 *
 * @see https://docs.sonarsource.com/sonarqube-server/analyzing-source-code/importing-external-issues/generic-issue-import-format
 */
final readonly class ReportsForSonar
{
    /**
     * @param string $directory
     */
    public function __construct(
        private string $directory,
    ) {
    }

    /**
     * @return int
     */
    public function write(): int
    {
        $this->joinJunit();
        $this->convertPhpcs();

        return 0;
    }

    /**
     * @return void
     */
    private function joinJunit(): void
    {
        $joined = new DOMDocument('1.0', 'UTF-8');
        $suites = $joined->createElement('testsuites');
        $joined->appendChild($suites);

        foreach (glob($this->directory.'/junit/*.xml') ?: [] as $path) {
            $report = new DOMDocument();
            $report->load($path);

            foreach ($report->documentElement->childNodes ?? [] as $suite) {
                $suites->appendChild($joined->importNode($suite, true));
            }
        }

        $joined->save($this->directory.'/junit.xml');
    }

    /**
     * @return void
     */
    private function convertPhpcs(): void
    {
        $report = json_decode((string) file_get_contents($this->directory.'/phpcs.json'), true, flags: JSON_THROW_ON_ERROR);
        $rules = [];
        $issues = [];

        foreach ($report['files'] as $path => $file) {
            foreach ($file['messages'] as $message) {
                $rules[$message['source']] = [
                    'id' => $message['source'],
                    'name' => $message['source'],
                    'description' => 'phpcs.xml.dist',
                    'engineId' => 'phpcs',
                    'cleanCodeAttribute' => 'FORMATTED',
                    'impacts' => [['softwareQuality' => 'MAINTAINABILITY', 'severity' => 'LOW']],
                ];
                $issues[] = [
                    'ruleId' => $message['source'],
                    'primaryLocation' => [
                        'message' => $message['message'],
                        'filePath' => $path,
                        'textRange' => ['startLine' => $message['line']],
                    ],
                ];
            }
        }

        file_put_contents(
            $this->directory.'/phpcs-sonarqube.json',
            json_encode(['rules' => array_values($rules), 'issues' => $issues], JSON_THROW_ON_ERROR),
        );
    }
}
