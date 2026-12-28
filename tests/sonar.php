<?php

declare(strict_types=1);

/*
 * O que o run-sonar.sh e o CI fazem em PHP:
 *
 *   php tests/sonar.php reports   prepara os relatórios que o SonarQube lê
 *   php tests/sonar.php summary   mostra o que ele achou, e termina com erro se
 *                                 houver algo a corrigir
 */

use App\Tests\Sonar\ReportsForSonar;
use App\Tests\Sonar\SonarSummary;

require __DIR__.'/../vendor/autoload.php';

$status = match ($argv[1] ?? '') {
    'reports' => new ReportsForSonar(__DIR__.'/../reports')->write(),
    'summary' => new SonarSummary()->print((string) stream_get_contents(STDIN)),
    default => 2,
};

exit($status);
