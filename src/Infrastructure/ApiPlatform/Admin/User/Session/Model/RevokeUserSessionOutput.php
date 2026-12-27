<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Admin\User\Session\Model;

use App\Application\Admin\DTO\User\Session\Response\RevokeUserSessionResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de DELETE
 * /{_locale}/api/admin/users/{userId}/sessions/{sessionId}:
 *
 *     {"success": true, "data": {"user_id": 42, "session_id": 9}, "message": "User session revoked successfully"}
 *
 * Mapeado do RevokeUserSessionResponse pelo auto-mapping
 * (#[AutoMapFromDto] + GenericOutputMapper): `data` recebe o DTO inteiro
 * e `message` vem de RevokeUserSessionResponse::$message. É esta classe que o
 * controller serializa e que o Swagger documenta.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
#[AutoMapFromDto(RevokeUserSessionResponse::class)]
final readonly class RevokeUserSessionOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Admin\DTO\User\Session\Response\RevokeUserSessionResponse $data
     * @param string|null $message
     */
    public function __construct(
        public RevokeUserSessionResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
