<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\UseCase\Get;

use App\Application\KeyPair\DTO\Get\Response\GetVaultKeyPairResponse;
use App\Application\KeyPair\Port\VaultKeyPairStoreInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * O estado do par de chaves do cofre (GET /owner/vault-keys, ROLE_OWNER).
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final readonly class GetVaultKeyPairUseCase
{
    /**
     * @param \App\Application\KeyPair\Port\VaultKeyPairStoreInterface $store
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private VaultKeyPairStoreInterface $store,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return \App\Application\KeyPair\DTO\Get\Response\GetVaultKeyPairResponse
     */
    public function execute(): GetVaultKeyPairResponse
    {
        return GetVaultKeyPairResponse::success(
            keyPair: $this->store->summary(),
            message: $this->translator->trans('Key pair retrieved successfully'),
        );
    }
}
