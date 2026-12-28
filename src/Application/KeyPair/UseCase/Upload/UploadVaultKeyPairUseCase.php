<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\UseCase\Upload;

use App\Application\KeyPair\DTO\Upload\Request\UploadVaultKeyPairRequest;
use App\Application\KeyPair\DTO\Upload\Response\UploadVaultKeyPairResponse;
use App\Application\KeyPair\Port\VaultKeyPairStoreInterface;
use App\Application\KeyPair\Shared\VaultKeyPair;
use App\Application\KeyPair\Shared\VaultKeyPairReplacer;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Confere e grava um par enviado no lugar do atual (POST /owner/vault-keys/upload,
 * ROLE_OWNER). As regras da troca estão no VaultKeyPairReplacer.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final readonly class UploadVaultKeyPairUseCase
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
     * @param \App\Application\KeyPair\DTO\Upload\Request\UploadVaultKeyPairRequest $request
     *
     * @return \App\Application\KeyPair\DTO\Upload\Response\UploadVaultKeyPairResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(UploadVaultKeyPairRequest $request): UploadVaultKeyPairResponse
    {
        $this->requestValidator->validate($request, 'owner_upload_vault_key_pair_request', ['actor' => $request->actorId]);

        $keyPair = $this->replacer->replace(
            AuditAction::VaultKeysUploaded,
            $request->actorId,
            (string) $request->password,
            $request->ip,
            fn(): VaultKeyPair => $this->store->import(
                (string) $request->privateKey,
                (string) $request->publicKey,
            ),
        );

        return UploadVaultKeyPairResponse::success(
            keyPair: $keyPair,
            message: $this->translator->trans('Key pair uploaded successfully'),
        );
    }
}
