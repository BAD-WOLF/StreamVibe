<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\Update\Request;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do UpdateSettingUseCase (POST /owner/settings/{name}, corpo
 * {"value": "debug"}).
 *
 * O valor é sempre texto, como num .env ("true", "info", "https://..."),
 * e o formato é conferido pela definição da configuração
 * (SettingDefinition), no UseCase. É também o corpo documentado no
 * Swagger (input da EntryPoint): o resto fica fora com #[Ignore].
 *
 * - name: a variável (URL);
 * - actorId: o owner (usuário do JWT) — nunca do corpo;
 * - origin / secure: a Origin da requisição e se ela chegou por HTTPS. O
 *   UseCase não deixa o owner gravar um CORS_ALLOW_ORIGIN que bloqueie a
 *   própria página, nem ligar o JWT_REFRESH_COOKIE_SECURE numa API sem
 *   HTTPS (o cookie da sessão deixaria de ir e ninguém continuaria logado).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class UpdateSettingRequest {
    /**
     * @param string      $name
     * @param int         $actorId
     * @param string|null $value   null = o corpo não trouxe "value"
     * @param string|null $origin
     * @param bool        $secure
     */
    public function __construct(
        #[Ignore]
        #[Assert\Regex(pattern: '/^[A-Z][A-Z0-9_]{0,63}$/', message: 'Name must be the name of an environment variable')]
        public private(set) string $name {
            /**
             * @return string
             */ get => $this->name;
        },
        #[Ignore]
        #[Assert\Positive(message: 'Actor ID must be a positive integer')]
        public private(set) int $actorId {
            /**
             * @return int
             */ get => $this->actorId;
        },
        #[Assert\NotNull(message: 'Value is required (an empty text clears it, when the setting allows)')]
        public private(set) ?string $value {
            /**
             * @return string|null
             */ get => $this->value;
        },
        #[Ignore]
        public private(set) ?string $origin = null {
            /**
             * @return string|null
             */ get => $this->origin;
        },
        #[Ignore]
        public private(set) bool $secure = false {
            /**
             * @return bool
             */ get => $this->secure;
        },
    ) {
    }
}
