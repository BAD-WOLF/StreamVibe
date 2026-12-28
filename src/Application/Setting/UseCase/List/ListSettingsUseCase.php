<?php

declare(strict_types = 1);

namespace App\Application\Setting\UseCase\List;

use App\Application\Setting\DTO\List\Response\ListSettingsResponse;
use App\Application\Setting\DTO\Shared\Response\Model\SettingSummary;
use App\Application\Setting\Shared\SettingResolver;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use App\Domain\Setting\ValueObject\SettingDefinition;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * As configurações do painel do owner (GET /owner/settings, ROLE_OWNER):
 * cada variável do catálogo com o override do banco e as fontes do
 * ambiente, segredos sem o valor, e depois o resto do que os arquivos .env
 * e o cofre definem (SettingResolver::definitions()).
 *
 * Não tem Request DTO: o endpoint não recebe nada.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class ListSettingsUseCase
{
    /**
     * @param \App\Domain\Setting\Repository\SettingOverrideRepositoryInterface $overrideRepository
     * @param \App\Application\Setting\Shared\SettingResolver                 $resolver
     * @param \Symfony\Contracts\Translation\TranslatorInterface              $translator
     */
    public function __construct(
        private SettingOverrideRepositoryInterface $overrideRepository,
        private SettingResolver $resolver,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return \App\Application\Setting\DTO\List\Response\ListSettingsResponse
     */
    public function execute(): ListSettingsResponse
    {
        $overrides = $this->overrideRepository->all();

        return ListSettingsResponse::success(
            settings: array_map(
                fn(SettingDefinition $definition): SettingSummary => $this->resolver->summary(
                    $definition,
                    $overrides[$definition->name] ?? null,
                ),
                $this->resolver->definitions(),
            ),
            message: $this->translator->trans('Settings retrieved successfully'),
        );
    }
}
