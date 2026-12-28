<?php

declare(strict_types = 1);

namespace App\Application\Setting\UseCase\Front;

use App\Application\Setting\DTO\Front\Response\GetFrontSettingsResponse;
use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Application\Setting\Shared\SettingResolver;
use App\Domain\Setting\Service\SettingCatalog;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingGroup;
use LogicException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A configuração do front (GET /settings/front, pública): o que vale em
 * cada FRONT_* — o override do owner ou o ambiente.
 *
 * Pública de propósito: o front a busca antes do login (é dela que ele
 * tira o endereço da API e a CSP), e o servidor de dev do Vite, ao subir
 * (os hosts aceitos). Nenhuma FRONT_* é segredo.
 *
 * Os overrides vêm do cache que a configuração em execução usa
 * (SettingOverrideCacheInterface): com o banco fora do ar a rota responde
 * com o ambiente.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class GetFrontSettingsUseCase
{
    /**
     * @param \App\Domain\Setting\Service\SettingCatalog                  $catalog
     * @param \App\Application\Setting\Shared\SettingResolver             $resolver
     * @param \App\Application\Setting\Port\SettingOverrideCacheInterface $overrideCache
     * @param \Symfony\Contracts\Translation\TranslatorInterface          $translator
     */
    public function __construct(
        private SettingCatalog $catalog,
        private SettingResolver $resolver,
        private SettingOverrideCacheInterface $overrideCache,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return \App\Application\Setting\DTO\Front\Response\GetFrontSettingsResponse
     */
    public function execute(): GetFrontSettingsResponse
    {
        return GetFrontSettingsResponse::success(
            apiUrl: $this->optional('FRONT_API_URL'),
            allowedHosts: $this->items('FRONT_ALLOWED_HOSTS'),
            cspConnectSrc: $this->items('FRONT_CSP_CONNECT_SRC'),
            cspImgSrc: $this->items('FRONT_CSP_IMG_SRC'),
            cspFrameSrc: $this->items('FRONT_CSP_FRAME_SRC'),
            sentryDsn: $this->optional('FRONT_SENTRY_DSN'),
            message: $this->translator->trans('Front settings retrieved successfully'),
        );
    }

    /**
     * @param string $name
     *
     * @return string "" quando não está definida
     */
    private function value(string $name): string
    {
        return (string) $this->resolver->value($this->definition($name), $this->overrideCache->value($name));
    }

    /**
     * @param string $name
     *
     * @return string|null null quando está vazia
     */
    private function optional(string $name): ?string
    {
        $value = $this->value($name);

        return $value === '' ? null : $value;
    }

    /**
     * @param string $name
     *
     * @return list<string>
     */
    private function items(string $name): array
    {
        return $this->definition($name)->items($this->value($name));
    }

    /**
     * @param string $name
     *
     * @return \App\Domain\Setting\ValueObject\SettingDefinition
     */
    private function definition(string $name): SettingDefinition
    {
        foreach ($this->catalog->inGroup(SettingGroup::Front) as $definition) {
            if ($definition->name === $name) {
                return $definition;
            }
        }

        throw new LogicException(sprintf('%s is not a front setting of the SettingCatalog', $name));
    }
}
