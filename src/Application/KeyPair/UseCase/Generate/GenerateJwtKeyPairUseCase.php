<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\UseCase\Generate;

use App\Application\KeyPair\DTO\Generate\Request\GenerateJwtKeyPairRequest;
use App\Application\KeyPair\DTO\Generate\Response\GenerateJwtKeyPairResponse;
use App\Application\KeyPair\Port\JwtKeyPairStoreInterface;
use App\Application\KeyPair\Shared\JwtKeyPair;
use App\Application\KeyPair\Shared\JwtKeyPairReplacer;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gera um par novo no lugar do atual (POST /owner/jwt-keys/generate,
 * ROLE_OWNER). As regras da troca estão no JwtKeyPairReplacer.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class GenerateJwtKeyPairUseCase
{
    /**
     * @param \App\Application\KeyPair\Port\JwtKeyPairStoreInterface $store
     * @param \App\Application\KeyPair\Shared\JwtKeyPairReplacer $replacer
     * @param \App\Application\Shared\RequestValidator $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private JwtKeyPairStoreInterface $store,
        private JwtKeyPairReplacer $replacer,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\KeyPair\DTO\Generate\Request\GenerateJwtKeyPairRequest $request
     *
     * @return \App\Application\KeyPair\DTO\Generate\Response\GenerateJwtKeyPairResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(GenerateJwtKeyPairRequest $request): GenerateJwtKeyPairResponse
    {
        $this->requestValidator->validate($request, 'owner_generate_jwt_key_pair_request', ['actor' => $request->actorId]);

        $keyPair = $this->replacer->replace(
            AuditAction::JwtKeysGenerated,
            $request->actorId,
            (string) $request->password,
            $request->ip,
            fn(): JwtKeyPair => $this->store->generate(),
        );

        return GenerateJwtKeyPairResponse::success(
            keyPair: $keyPair,
            message: $this->translator->trans('Key pair generated successfully'),
        );
    }
}
