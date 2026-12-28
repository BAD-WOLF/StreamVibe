<?php

declare(strict_types = 1);

namespace App\Infrastructure\Setting;

use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Infrastructure\Logging\FileLogger;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

/**
 * Aplica o LOG_LEVEL do painel do owner ao arquivo de log (FileLogger) no
 * começo de cada requisição — sem override, o do ambiente.
 *
 * O LOG_LEVEL não pode vir pelo %env(setting:...)% como as outras
 * configurações: o logger nasce antes do banco (a conexão registra as
 * consultas nele), e o override mora no banco. O que é registrado antes
 * deste listener (o boot do kernel) usa o nível do ambiente, como os
 * comandos do console.
 *
 * Prioridade 1024: antes dos listeners do Symfony que registram alguma
 * coisa (roteamento, firewall).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 1024)]
final readonly class LogLevelOverrideListener
{
    /**
     * @param \App\Infrastructure\Logging\FileLogger                      $fileLogger
     * @param \App\Application\Setting\Port\SettingOverrideCacheInterface $overrides
     */
    public function __construct(
        private FileLogger $fileLogger,
        private SettingOverrideCacheInterface $overrides,
    ) {
    }

    /**
     * @param \Symfony\Component\HttpKernel\Event\RequestEvent $event
     *
     * @return void
     */
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        try {
            $level = $this->overrides->value('LOG_LEVEL');
        } catch (Throwable) {
            $level = null;
        }

        $this->fileLogger->overrideMinimumLevel($level);
    }
}
