<?php

declare(strict_types=1);

/*
 * NOTA (dez/2026): só para o PHPStan (phpstan.dist.neon). Com a aplicação de
 * console ele confere os argumentos e as opções que cada comando pede.
 */

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__) . '/.env');

return new Application(new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']));
