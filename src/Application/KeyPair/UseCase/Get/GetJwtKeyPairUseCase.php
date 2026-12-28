<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\UseCase\Get;

use App\Application\KeyPair\DTO\Get\Response\GetJwtKeyPairResponse;
use App\Application\KeyPair\Port\JwtKeyPairStoreInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * O estado do par de chaves do JWT (GET /owner/jwt-keys, ROLE_OWNER).
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class GetJwtKeyPairUseCase
{
    /**
     * @param \App\Application\KeyPair\Port\JwtKeyPairStoreInterface $store
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private JwtKeyPairStoreInterface $store,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return \App\Application\KeyPair\DTO\Get\Response\GetJwtKeyPairResponse
     */
    public function execute(): GetJwtKeyPairResponse
    {
        return GetJwtKeyPairResponse::success(
            keyPair: $this->store->summary(),
            message: $this->translator->trans('Key pair retrieved successfully'),
        );
    }
}
