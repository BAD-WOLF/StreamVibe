<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Account\Sessions\List\Model;

use App\Application\Account\DTO\Sessions\List\Response\ListOwnSessionsResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de GET /{_locale}/api/me/sessions:
 *
 *     {
 *       "success": true,
 *       "data": {"current": 9, "sessions": [{"id": 9, "created_at": "...", "last_used_at": "...",
 *                "expires_at": "...", "ip": "203.0.113.10", "user_agent": "..."}]},
 *       "message": "Sessions retrieved successfully"
 *     }
 *
 * Mapeado do ListOwnSessionsResponse pelo auto-mapping (#[AutoMapFromDto] +
 * GenericOutputMapper): `data` recebe o DTO inteiro e `message` vem de
 * ListOwnSessionsResponse::$message. É esta classe que o controller serializa e que o
 * Swagger documenta.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[AutoMapFromDto(ListOwnSessionsResponse::class)]
final readonly class ListOwnSessionsOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Account\DTO\Sessions\List\Response\ListOwnSessionsResponse $data
     * @param string|null $message
     */
    public function __construct(
        public ListOwnSessionsResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
