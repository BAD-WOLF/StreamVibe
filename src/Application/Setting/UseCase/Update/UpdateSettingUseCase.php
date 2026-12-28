<?php

declare(strict_types = 1);

namespace App\Application\Setting\UseCase\Update;

use App\Application\Admin\Shared\AuditTrail;
use App\Application\Setting\DTO\Update\Request\UpdateSettingRequest;
use App\Application\Setting\DTO\Update\Response\UpdateSettingResponse;
use App\Application\Setting\Port\SettingCipherInterface;
use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Application\Setting\Port\SettingValueTesterInterface;
use App\Application\Setting\Shared\SettingResolver;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\Exception\UserValidationException;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingValueViolation;
use App\Domain\User\Repository\UserRepositoryInterface;
use DateTimeImmutable;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Grava o override de uma configuração (POST /owner/settings/{name},
 * ROLE_OWNER): o valor passa a valer por cima do ambiente a partir da
 * próxima requisição.
 *
 * - 404: a variável não existe (nem no catálogo, nem no ambiente); 422:
 *   ela não é sobrescrevível (as que só o ambiente conhece também não);
 * - 400: o valor não serve para o tipo (SettingDefinition), ou trancaria o
 *   painel — um CORS_ALLOW_ORIGIN que não aceita a origem da própria
 *   página, ou o JWT_REFRESH_COOKIE_SECURE ligado numa API sem HTTPS —, ou
 *   não funciona: o servidor de email ou o TMDB recusou
 *   (SettingValueTesterInterface);
 * - 409: o override já tem esse valor.
 *
 * Um segredo vai cifrado para o banco, e o log de auditoria não guarda o
 * valor dele (details.secret = true); nos outros, value e previous_value.
 * O registro e o override vão para o banco na mesma transação.
 *
 * NOTA (dez/2026): criado com as configurações do owner. O teste do valor
 * antes de gravar entrou na revisão da fase 4.
 */
final readonly class UpdateSettingUseCase
{
    /**
     * @param \App\Domain\Setting\Repository\SettingOverrideRepositoryInterface $overrideRepository
     * @param \App\Domain\User\Repository\UserRepositoryInterface               $userRepository
     * @param \App\Application\Setting\Shared\SettingResolver                   $resolver
     * @param \App\Application\Setting\Port\SettingCipherInterface              $cipher
     * @param \App\Application\Setting\Port\SettingOverrideCacheInterface       $overrideCache
     * @param \App\Application\Setting\Port\SettingValueTesterInterface         $valueTester
     * @param \App\Application\Admin\Shared\AuditTrail                          $auditTrail
     * @param \App\Application\Shared\RequestValidator                          $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface                $translator
     */
    public function __construct(
        private SettingOverrideRepositoryInterface $overrideRepository,
        private UserRepositoryInterface $userRepository,
        private SettingResolver $resolver,
        private SettingCipherInterface $cipher,
        private SettingOverrideCacheInterface $overrideCache,
        private SettingValueTesterInterface $valueTester,
        private AuditTrail $auditTrail,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Setting\DTO\Update\Request\UpdateSettingRequest $request
     *
     * @return \App\Application\Setting\DTO\Update\Response\UpdateSettingResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(UpdateSettingRequest $request): UpdateSettingResponse
    {
        $this->requestValidator->validate($request, 'owner_update_setting_request', ['setting' => $request->name]);

        $definition = $this->resolver->definition($request->name)
            ?? throw BusinessLogicException::notFound('Setting', $request->name);

        if (!$definition->overridable) {
            throw BusinessLogicException::invalidOperation(
                $definition->name,
                $this->translator->trans('This setting can only be changed on the server'),
            );
        }

        $value = $definition->normalize((string) $request->value);
        $this->refuse($definition->violation($value) ?? $this->lockout($definition, $value, $request));

        $override = $this->overrideRepository->findByName($definition->name);
        $previous = $override === null ? null : $this->resolver->overrideValue($override);

        if ($previous === $value) {
            throw BusinessLogicException::noChange($this->translator->trans('This setting already has this value'));
        }

        // por último: pode levar alguns segundos (fala com o serviço)
        $this->refuse($this->valueTester->violation($definition, $value));

        $actor = $this->userRepository->findById($request->actorId)
            ?? throw UserNotFoundException::withId($request->actorId);
        $stored = $definition->secret ? $this->cipher->encrypt($value) : $value;
        $now = new DateTimeImmutable();

        if ($override === null) {
            $override = new SettingOverride(
                name: $definition->name,
                value: $stored,
                encrypted: $definition->secret,
                updatedAt: $now,
                updatedById: $actor->getId(),
                updatedByEmail: $actor->getEmail(),
            );
        } else {
            $override->change($stored, $definition->secret, $now, $actor->getId(), $actor->getEmail());
        }

        $this->auditTrail->recordSetting(
            AuditAction::SettingChanged,
            $actor,
            $definition->name,
            $definition->secret
                ? ['secret' => true]
                : ['value' => $value, 'previous_value' => $previous ?? $this->resolver->value($definition, null)],
            flush: false,
        );
        $this->overrideRepository->save($override);
        $this->overrideCache->clear();

        return UpdateSettingResponse::success(
            setting: $this->resolver->summary($definition, $override),
            message: $this->translator->trans('Setting updated successfully'),
        );
    }

    /**
     * @param \App\Domain\Setting\ValueObject\SettingValueViolation|null $violation null = o valor serve
     *
     * @return void
     *
     * @throws \App\Domain\Exception\UserValidationException
     */
    private function refuse(?SettingValueViolation $violation): void
    {
        if ($violation !== null) {
            throw UserValidationException::multipleValidationErrors([
                'value' => $this->translator->trans($violation->message, $violation->parameters),
            ]);
        }
    }

    /**
     * Um valor que trancaria o painel para quem está nele.
     *
     * @param \App\Domain\Setting\ValueObject\SettingDefinition                $definition
     * @param string                                                           $value
     * @param \App\Application\Setting\DTO\Update\Request\UpdateSettingRequest $request
     *
     * @return \App\Domain\Setting\ValueObject\SettingValueViolation|null
     */
    private function lockout(SettingDefinition $definition, string $value, UpdateSettingRequest $request): ?SettingValueViolation
    {
        return match (true) {
            $definition->name === 'CORS_ALLOW_ORIGIN'
                && $request->origin !== null
                && $value !== '*'
                && preg_match('{'.$value.'}i', $request->origin) !== 1
                => new SettingValueViolation(
                    'This value does not allow the origin of this page ({origin}): the panel would lose access to the API',
                    ['{origin}' => $request->origin],
                ),
            $definition->name === 'JWT_REFRESH_COOKIE_SECURE' && $value === 'true' && !$request->secure
                => new SettingValueViolation(
                    'The API is not on HTTPS: with this on, the session cookie stops being sent and every session ends',
                ),
            default => null,
        };
    }
}
