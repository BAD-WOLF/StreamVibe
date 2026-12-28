<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\Front\Model;

use App\Application\Setting\DTO\Front\Response\GetFrontSettingsResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de GET /{_locale}/api/settings/front:
 *
 *     {"success": true, "data": {"api_url": null, "allowed_hosts": ["*"], ...},
 *      "message": "Front settings retrieved successfully"}
 *
 * Mapeado do GetFrontSettingsResponse pelo auto-mapping (#[AutoMapFromDto]
 * + GenericOutputMapper).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AutoMapFromDto(GetFrontSettingsResponse::class)]
final readonly class GetFrontSettingsOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Setting\DTO\Front\Response\GetFrontSettingsResponse $data
     * @param string|null                                                         $message
     */
    public function __construct(
        public GetFrontSettingsResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
