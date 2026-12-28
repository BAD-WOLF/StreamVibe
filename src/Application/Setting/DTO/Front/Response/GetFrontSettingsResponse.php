<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\Front\Response;

use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Resposta do GetFrontSettingsUseCase (GET /settings/front): a
 * configuração do front, um campo por variável FRONT_*.
 *
 *     {"api_url": null, "allowed_hosts": ["*"],
 *      "csp_connect_src": [], "csp_img_src": ["https://image.tmdb.org"],
 *      "csp_frame_src": ["https://www.youtube-nocookie.com"],
 *      "sentry_dsn": null}
 *
 * - api_url (FRONT_API_URL): o endereço da API; null = o do build
 *   (VITE_BACKEND_API_DOMAIN). Pode ter {hostname} (o host da página);
 * - allowed_hosts (FRONT_ALLOWED_HOSTS): os hosts que o servidor de dev
 *   do Vite aceita; ["*"] = qualquer um;
 * - csp_* (FRONT_CSP_CONNECT_SRC, _IMG_SRC, _FRAME_SRC): as origens que a
 *   CSP do front libera, além da própria API;
 * - sentry_dsn (FRONT_SENTRY_DSN): para onde vão os erros que acontecem no
 *   navegador; null = para lugar nenhum.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class GetFrontSettingsResponse
{
    /**
     * @param string|null  $apiUrl
     * @param list<string> $allowedHosts
     * @param list<string> $cspConnectSrc
     * @param list<string> $cspImgSrc
     * @param list<string> $cspFrameSrc
     * @param string|null  $sentryDsn
     * @param string|null  $message
     */
    public function __construct(
        #[SerializedName('api_url')]
        public private(set) ?string $apiUrl {
            /**
             * @return string|null
             */ get => $this->apiUrl;
        },
        #[SerializedName('allowed_hosts')]
        public private(set) array $allowedHosts {
            /**
             * @return list<string>
             */ get => $this->allowedHosts;
        },
        #[SerializedName('csp_connect_src')]
        public private(set) array $cspConnectSrc {
            /**
             * @return list<string>
             */ get => $this->cspConnectSrc;
        },
        #[SerializedName('csp_img_src')]
        public private(set) array $cspImgSrc {
            /**
             * @return list<string>
             */ get => $this->cspImgSrc;
        },
        #[SerializedName('csp_frame_src')]
        public private(set) array $cspFrameSrc {
            /**
             * @return list<string>
             */ get => $this->cspFrameSrc;
        },
        #[SerializedName('sentry_dsn')]
        public private(set) ?string $sentryDsn = null {
            /**
             * @return string|null
             */ get => $this->sentryDsn;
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
     * @param string|null  $apiUrl
     * @param list<string> $allowedHosts
     * @param list<string> $cspConnectSrc
     * @param list<string> $cspImgSrc
     * @param list<string> $cspFrameSrc
     * @param string|null  $sentryDsn
     * @param string|null  $message
     *
     * @return self
     */
    public static function success(
        ?string $apiUrl,
        array $allowedHosts,
        array $cspConnectSrc,
        array $cspImgSrc,
        array $cspFrameSrc,
        ?string $sentryDsn = null,
        ?string $message = null,
    ): self {
        return new self(
            apiUrl: $apiUrl,
            allowedHosts: $allowedHosts,
            cspConnectSrc: $cspConnectSrc,
            cspImgSrc: $cspImgSrc,
            cspFrameSrc: $cspFrameSrc,
            sentryDsn: $sentryDsn,
            message: $message,
        );
    }
}
