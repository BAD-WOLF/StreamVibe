<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\UseCase\Upload;

use App\Application\KeyPair\DTO\Upload\Request\UploadJwtKeyPairRequest;
use App\Application\KeyPair\DTO\Upload\Response\UploadJwtKeyPairResponse;
use App\Application\KeyPair\Port\JwtKeyPairStoreInterface;
use App\Application\KeyPair\Shared\JwtKeyPair;
use App\Application\KeyPair\Shared\JwtKeyPairReplacer;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Confere e grava um par enviado no lugar do atual (POST /owner/jwt-keys/upload,
 * ROLE_OWNER). As regras da troca estão no JwtKeyPairReplacer.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class UploadJwtKeyPairUseCase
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
     * @param \App\Application\KeyPair\DTO\Upload\Request\UploadJwtKeyPairRequest $request
     *
     * @return \App\Application\KeyPair\DTO\Upload\Response\UploadJwtKeyPairResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(UploadJwtKeyPairRequest $request): UploadJwtKeyPairResponse
    {
        $this->requestValidator->validate($request, 'owner_upload_jwt_key_pair_request', ['actor' => $request->actorId]);

        $keyPair = $this->replacer->replace(
            AuditAction::JwtKeysUploaded,
            $request->actorId,
            (string) $request->password,
            $request->ip,
            fn(): JwtKeyPair => $this->store->import(
                (string) $request->privateKey,
                (string) $request->publicKey,
                $request->passphrase,
            ),
        );

        return UploadJwtKeyPairResponse::success(
            keyPair: $keyPair,
            message: $this->translator->trans('Key pair uploaded successfully'),
        );
    }
}
