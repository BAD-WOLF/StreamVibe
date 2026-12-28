<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Account\Sessions\Revoke\Model;

use App\Application\Account\DTO\Sessions\Revoke\Response\RevokeOwnSessionResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de DELETE /{_locale}/api/me/sessions/{sessionId}:
 *
 *     {"success": true, "data": {"session_id": 9}, "message": "Session ended successfully"}
 *
 * Mapeado do RevokeOwnSessionResponse pelo auto-mapping (#[AutoMapFromDto] +
 * GenericOutputMapper): `data` recebe o DTO inteiro e `message` vem de
 * RevokeOwnSessionResponse::$message. É esta classe que o controller serializa e que o
 * Swagger documenta.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[AutoMapFromDto(RevokeOwnSessionResponse::class)]
final readonly class RevokeOwnSessionOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Account\DTO\Sessions\Revoke\Response\RevokeOwnSessionResponse $data
     * @param string|null $message
     */
    public function __construct(
        public RevokeOwnSessionResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
