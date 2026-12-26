<?php

declare(strict_types = 1);

namespace App\Application\Setting\UseCase\Reset;

use App\Application\Admin\Shared\AuditTrail;
use App\Application\Setting\DTO\Reset\Request\ResetSettingRequest;
use App\Application\Setting\DTO\Reset\Response\ResetSettingResponse;
use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Application\Setting\Shared\SettingResolver;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use App\Domain\User\Repository\UserRepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Remove o override de uma configuração (DELETE /owner/settings/{name},
 * ROLE_OWNER, e o comando app:setting:reset): volta a valer o ambiente a
 * partir da próxima requisição.
 *
 * - 404: a variável não existe (nem no catálogo, nem no ambiente); 422:
 *   ela não é sobrescrevível (as que só o ambiente conhece também não);
 * - 409: ela não tem override.
 *
 * Pelo console (actorId null) é a saída quando um override tranca o painel.
 * O log de auditoria guarda o valor que saiu (previous_value), menos o de
 * um segredo (details.secret = true); o registro e a remoção vão para o
 * banco na mesma transação.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class ResetSettingUseCase {
    /**
     * @param \App\Domain\Setting\Repository\SettingOverrideRepositoryInterface $overrideRepository
     * @param \App\Domain\User\Repository\UserRepositoryInterface               $userRepository
     * @param \App\Application\Setting\Shared\SettingResolver                   $resolver
     * @param \App\Application\Setting\Port\SettingOverrideCacheInterface       $overrideCache
     * @param \App\Application\Admin\Shared\AuditTrail                          $auditTrail
     * @param \App\Application\Shared\RequestValidator                          $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface                $translator
     */
    public function __construct(
        private SettingOverrideRepositoryInterface $overrideRepository,
        private UserRepositoryInterface $userRepository,
        private SettingResolver $resolver,
        private SettingOverrideCacheInterface $overrideCache,
        private AuditTrail $auditTrail,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Setting\DTO\Reset\Request\ResetSettingRequest $request
     *
     * @return \App\Application\Setting\DTO\Reset\Response\ResetSettingResponse
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(ResetSettingRequest $request): ResetSettingResponse {
        $this->requestValidator->validate($request, 'owner_reset_setting_request', ['setting' => $request->name]);

        $definition = $this->resolver->definition($request->name)
            ?? throw BusinessLogicException::notFound('Setting', $request->name);

        if (!$definition->overridable) {
            throw BusinessLogicException::invalidOperation(
                sprintf('reset %s', $definition->name),
                $this->translator->trans('This setting can only be changed on the server'),
            );
        }

        $override = $this->overrideRepository->findByName($definition->name)
            ?? throw BusinessLogicException::noChange($this->translator->trans('This setting has no override'));

        $actor = $request->actorId === null
            ? null
            : $this->userRepository->findById($request->actorId) ?? throw UserNotFoundException::withId($request->actorId);

        $this->auditTrail->recordSetting(
            AuditAction::SettingReset,
            $actor,
            $definition->name,
            $definition->secret ? ['secret' => true] : ['previous_value' => $this->resolver->overrideValue($override)],
            flush: false,
        );
        $this->overrideRepository->remove($override);
        $this->overrideCache->clear();

        return ResetSettingResponse::success(
            setting: $this->resolver->summary($definition, null),
            message: $this->translator->trans('Setting override removed successfully'),
        );
    }
}
