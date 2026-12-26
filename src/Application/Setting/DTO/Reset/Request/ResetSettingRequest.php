<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\Reset\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do ResetSettingUseCase (DELETE /owner/settings/{name} e o comando
 * app:setting:reset).
 *
 * actorId null = o console (quem tem acesso ao servidor): é a saída quando
 * um override tranca o painel (um CORS_ALLOW_ORIGIN que bloqueia o front,
 * por exemplo). Pela API o actorId sempre vem do JWT.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class ResetSettingRequest {
    /**
     * @param string   $name
     * @param int|null $actorId
     */
    public function __construct(
        #[Assert\Regex(pattern: '/^[A-Z][A-Z0-9_]{0,63}$/', message: 'Name must be the name of an environment variable')]
        public private(set) string $name {
            /**
             * @return string
             */ get => $this->name;
        },
        #[Assert\Positive(message: 'Actor ID must be a positive integer')]
        public private(set) ?int $actorId {
            /**
             * @return int|null
             */ get => $this->actorId;
        },
    ) {
    }
}
