<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\List\Model;

use App\Application\Setting\DTO\List\Response\ListSettingsResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de GET /{_locale}/api/owner/settings:
 *
 *     {"success": true, "data": {"settings": [...]}, "message": "Settings retrieved successfully"}
 *
 * Mapeado do ListSettingsResponse pelo auto-mapping (#[AutoMapFromDto] +
 * GenericOutputMapper): `data` recebe o DTO inteiro e `message` vem de
 * ListSettingsResponse::$message.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AutoMapFromDto(ListSettingsResponse::class)]
final readonly class ListSettingsOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Setting\DTO\List\Response\ListSettingsResponse $data
     * @param string|null                                                    $message
     */
    public function __construct(
        public ListSettingsResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
