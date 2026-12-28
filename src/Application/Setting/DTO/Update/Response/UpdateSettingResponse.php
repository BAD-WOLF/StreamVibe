<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\Update\Response;

use App\Application\Setting\DTO\Shared\Response\Model\SettingSummary;
use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Resposta do UpdateSettingUseCase (POST /owner/settings/{name}): a
 * configuração depois do override, como na lista.
 *
 *     {"setting": {"name": "LOG_LEVEL", ..., "override": {"value": "debug", ...}, "sources": [...]}}
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class UpdateSettingResponse
{
    /**
     * @param \App\Application\Setting\DTO\Shared\Response\Model\SettingSummary $setting
     * @param string|null                                                      $message
     */
    public function __construct(
        public private(set) SettingSummary $setting {
            /**
             * @return \App\Application\Setting\DTO\Shared\Response\Model\SettingSummary
             */ get => $this->setting;
        },
        #[Ignore]
        public private(set) ?string $message = null {
            /**
             * @return string|null
             */ get => $this->message;
        },
    ) {
    }

    /**
     * @param \App\Application\Setting\DTO\Shared\Response\Model\SettingSummary $setting
     * @param string|null                                                      $message
     *
     * @return self
     */
    public static function success(SettingSummary $setting, ?string $message = null): self
    {
        return new self(setting: $setting, message: $message);
    }
}
