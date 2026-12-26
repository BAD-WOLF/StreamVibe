<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\Reset\Model;

use App\Application\Setting\DTO\Reset\Response\ResetSettingResponse;
use App\Infrastructure\ApiPlatform\Shared\Attribute\AutoMapFromDto;

/**
 * Corpo de sucesso de DELETE /{_locale}/api/owner/settings/{name}:
 *
 *     {"success": true, "data": {"setting": {...}}, "message": "Setting override removed successfully"}
 *
 * Mapeado do ResetSettingResponse pelo auto-mapping (#[AutoMapFromDto] +
 * GenericOutputMapper). Nas operações DELETE o API Platform não liga o
 * Output ao Swagger: o corpo é documentado à mão na EntryPoint
 * (SuccessResponseSchema).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[AutoMapFromDto(ResetSettingResponse::class)]
final readonly class ResetSettingOutput {
    /**
     * Sempre true nesta classe (erros saem do ExceptionListener).
     */
    public bool $success;

    /**
     * @param \App\Application\Setting\DTO\Reset\Response\ResetSettingResponse $data
     * @param string|null                                                     $message
     */
    public function __construct(
        public ResetSettingResponse $data,
        public ?string $message = null,
    ) {
        $this->success = true;
    }
}
