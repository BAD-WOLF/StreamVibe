<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\Update\Model;

use App\Application\Setting\DTO\Update\Response\UpdateSettingResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de POST /{_locale}/api/owner/settings/{name}:
 *
 *     {"success": true, "data": {"setting": {...}}, "message": "Setting updated successfully"}
 *
 * Mapeado do UpdateSettingResponse pelo auto-mapping (#[AutoMapFromDto] +
 * GenericOutputMapper).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AutoMapFromDto(UpdateSettingResponse::class)]
final readonly class UpdateSettingOutput
{
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Setting\DTO\Update\Response\UpdateSettingResponse $data
     * @param string|null                                                       $message
     */
    public function __construct(
        public UpdateSettingResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
