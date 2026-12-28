<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Account\Sessions\RevokeOthers\Model;

use App\Application\Account\DTO\Sessions\RevokeOthers\Response\RevokeOtherSessionsResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de DELETE /{_locale}/api/me/sessions:
 *
 *     {"success": true, "data": {"revoked_sessions": 2}, "message": "The other sessions ended successfully"}
 *
 * Mapeado do RevokeOtherSessionsResponse pelo auto-mapping (#[AutoMapFromDto] +
 * GenericOutputMapper): `data` recebe o DTO inteiro e `message` vem de
 * RevokeOtherSessionsResponse::$message. É esta classe que o controller serializa e que o
 * Swagger documenta.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[AutoMapFromDto(RevokeOtherSessionsResponse::class)]
final readonly class RevokeOtherSessionsOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Account\DTO\Sessions\RevokeOthers\Response\RevokeOtherSessionsResponse $data
     * @param string|null $message
     */
    public function __construct(
        public RevokeOtherSessionsResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
