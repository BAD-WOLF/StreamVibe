<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\UseCase\Generate;

use App\Application\KeyPair\DTO\Generate\Request\GenerateVaultKeyPairRequest;
use App\Application\KeyPair\DTO\Generate\Response\GenerateVaultKeyPairResponse;
use App\Application\KeyPair\Port\VaultKeyPairStoreInterface;
use App\Application\KeyPair\Shared\VaultKeyPair;
use App\Application\KeyPair\Shared\VaultKeyPairReplacer;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gera um par novo no lugar do atual (POST /owner/vault-keys/generate,
 * ROLE_OWNER). As regras da troca estão no VaultKeyPairReplacer.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final readonly class GenerateVaultKeyPairUseCase
{
    /**
     * @param \App\Application\KeyPair\Port\VaultKeyPairStoreInterface $store
     * @param \App\Application\KeyPair\Shared\VaultKeyPairReplacer $replacer
     * @param \App\Application\Shared\RequestValidator $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private VaultKeyPairStoreInterface $store,
        private VaultKeyPairReplacer $replacer,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\KeyPair\DTO\Generate\Request\GenerateVaultKeyPairRequest $request
     *
     * @return \App\Application\KeyPair\DTO\Generate\Response\GenerateVaultKeyPairResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(GenerateVaultKeyPairRequest $request): GenerateVaultKeyPairResponse
    {
        $this->requestValidator->validate($request, 'owner_generate_vault_key_pair_request', ['actor' => $request->actorId]);

        $keyPair = $this->replacer->replace(
            AuditAction::VaultKeysGenerated,
            $request->actorId,
            (string) $request->password,
            $request->ip,
            fn(): VaultKeyPair => $this->store->generate(),
        );

        return GenerateVaultKeyPairResponse::success(
            keyPair: $keyPair,
            message: $this->translator->trans('Key pair generated successfully'),
        );
    }
}
