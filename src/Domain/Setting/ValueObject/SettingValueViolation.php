<?php

declare(strict_types = 1);

namespace App\Domain\Setting\ValueObject;

/**
 * Por que um valor não serve para uma configuração: a mensagem (em inglês,
 * traduzida no UseCase) e os parâmetros dela.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class SettingValueViolation
{
    /**
     * @param string                $message
     * @param array<string, string> $parameters
     */
    public function __construct(
        public string $message,
        public array $parameters = [],
    ) {
    }
}
