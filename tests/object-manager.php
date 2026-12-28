<?php

declare(strict_types=1);

/*
 * NOTA (dez/2026): só para o PHPStan (phpstan.dist.neon). Com o Doctrine à mão
 * ele confere as consultas (DQL) e o tipo de cada coluna contra o da entidade.
 * Não precisa do banco no ar.
 */

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__) . '/.env');

$kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();

return $kernel->getContainer()->get('doctrine')->getManager();
