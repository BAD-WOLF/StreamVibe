<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\List\Response;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Resposta do ListSettingsUseCase (GET /owner/settings): todas as
 * configurações do catálogo, na ordem do painel.
 *
 *     {"settings": [{"name": "APP_ENV", ...}, {"name": "FRONTEND_UI_DOMAIN", ...}]}
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class ListSettingsResponse
{
    /**
     * @param list<\App\Application\Setting\DTO\Shared\Response\Model\SettingSummary> $settings
     * @param string|null                                                            $message
     */
    public function __construct(
        public private(set) array $settings {
            /**
             * @return list<\App\Application\Setting\DTO\Shared\Response\Model\SettingSummary>
             */ get => $this->settings;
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
     * @param list<\App\Application\Setting\DTO\Shared\Response\Model\SettingSummary> $settings
     * @param string|null                                                            $message
     *
     * @return self
     */
    public static function success(array $settings, ?string $message = null): self
    {
        return new self(settings: $settings, message: $message);
    }
}
