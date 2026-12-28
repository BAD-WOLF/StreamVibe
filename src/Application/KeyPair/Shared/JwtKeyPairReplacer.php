<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\Shared;

use App\Application\Admin\Shared\AuditTrail;
use App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary;
use App\Application\KeyPair\Port\JwtKeyPairStoreInterface;
use App\Application\Shared\Port\PasswordConfirmationInterface;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\User\Repository\UserRepositoryInterface;
use SensitiveParameter;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * O que gerar e enviar um par têm em comum, nesta ordem: o disco deixa
 * trocar (409 se não), a senha do owner confere, o par novo está pronto, a
 * troca e o registro no log de auditoria — os dois ou nenhum.
 *
 * Os tokens de acesso emitidos antes param de valer na hora (vivem no máximo
 * 15 minutos); as sessões continuam, porque o refresh token não é assinado
 * com estas chaves.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class JwtKeyPairReplacer
{
    /**
     * @param \App\Application\KeyPair\Port\JwtKeyPairStoreInterface $store
     * @param \App\Application\Shared\Port\PasswordConfirmationInterface $passwordConfirmation
     * @param \App\Domain\User\Repository\UserRepositoryInterface $userRepository
     * @param \App\Application\Admin\Shared\AuditTrail $auditTrail
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private JwtKeyPairStoreInterface $store,
        private PasswordConfirmationInterface $passwordConfirmation,
        private UserRepositoryInterface $userRepository,
        private AuditTrail $auditTrail,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Domain\Audit\ValueObject\AuditAction $action
     * @param int $actorId
     * @param string $password
     * @param string $ip
     * @param callable(): \App\Application\KeyPair\Shared\JwtKeyPair $newKeyPair
     *
     * @return \App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary
     *
     * @throws \App\Domain\Exception\BusinessLogicException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\UserValidationException
     */
    public function replace(
        AuditAction $action,
        int $actorId,
        #[SensitiveParameter] string $password,
        string $ip,
        callable $newKeyPair,
    ): JwtKeyPairSummary {
        $actor = $this->userRepository->findById($actorId) ?? throw UserNotFoundException::withId($actorId);
        $current = $this->store->summary();

        if (!$current->writable) {
            throw BusinessLogicException::readOnlyServer(
                $this->translator->trans('The disk of this server does not allow changing the keys here: change them on the server and deploy again'),
            );
        }

        $this->passwordConfirmation->confirm($actor, $password, $ip);
        $keyPair = $newKeyPair();

        if ($current->problem === null && $keyPair->fingerprint === $current->fingerprint) {
            throw BusinessLogicException::noChange($this->translator->trans('This key pair is already the one in use'));
        }

        $this->store->replace($keyPair, fn() => $this->auditTrail->recordKeyPair($action, $actor, [
            'environment' => $current->environment,
            'fingerprint' => $keyPair->fingerprint,
            'previous_fingerprint' => $current->fingerprint,
        ]));

        return $this->store->summary();
    }
}
