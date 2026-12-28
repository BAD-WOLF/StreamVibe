<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Admin\User\Overview\Model;

use App\Application\Admin\DTO\User\Overview\Response\GetUsersOverviewResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de GET /{_locale}/api/admin/users/overview:
 *
 *     {"success": true, "data": {"total": 66, "verified": 53, ...}, "message": "Accounts overview retrieved successfully"}
 *
 * Mapeado do GetUsersOverviewResponse pelo auto-mapping (#[AutoMapFromDto] +
 * GenericOutputMapper): `data` recebe o DTO inteiro e `message` vem de
 * GetUsersOverviewResponse::$message. É esta classe que o controller
 * serializa e que o Swagger documenta.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
#[AutoMapFromDto(GetUsersOverviewResponse::class)]
final readonly class GetUsersOverviewOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Admin\DTO\User\Overview\Response\GetUsersOverviewResponse $data
     * @param string|null $message
     */
    public function __construct(
        public GetUsersOverviewResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
