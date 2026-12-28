<?php

declare(strict_types = 1);

namespace App\Application\Character\UseCase\Upload;

use App\Application\Admin\Shared\AuditTrail;
use App\Application\Character\DTO\Upload\Request\UploadCharactersRequest;
use App\Application\Character\DTO\Upload\Response\UploadCharactersResponse;
use App\Application\Character\Port\CharacterStoreInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\User\Repository\UserRepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Descompacta um zip de personagens e soma as imagens às que já estão
 * guardadas (POST /owner/characters, ROLE_OWNER).
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final readonly class UploadCharactersUseCase
{
    /**
     * @param \App\Application\Character\Port\CharacterStoreInterface $store
     * @param \App\Domain\User\Repository\UserRepositoryInterface $userRepository
     * @param \App\Application\Admin\Shared\AuditTrail $auditTrail
     * @param \App\Application\Shared\RequestValidator $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private CharacterStoreInterface $store,
        private UserRepositoryInterface $userRepository,
        private AuditTrail $auditTrail,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Character\DTO\Upload\Request\UploadCharactersRequest $request
     *
     * @return \App\Application\Character\DTO\Upload\Response\UploadCharactersResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(UploadCharactersRequest $request): UploadCharactersResponse
    {
        $this->requestValidator->validate($request, 'owner_upload_characters_request', ['actor' => $request->actorId]);
        $actor = $this->userRepository->findById($request->actorId) ?? throw UserNotFoundException::withId($request->actorId);

        if (!$this->store->writable()) {
            throw BusinessLogicException::readOnlyServer(
                $this->translator->trans('This server cannot save the characters: its disk is read-only or PHP has no zip extension'),
            );
        }

        $unpacked = $this->store->unpack((string) $request->file);
        $total = count($this->store->names());
        $this->auditTrail->recordCharacters(AuditAction::CharactersUploaded, $actor, [
            'added' => $unpacked->added,
            'repeated' => $unpacked->repeated,
            'damaged' => $unpacked->damaged,
            'ignored' => $unpacked->ignored,
            'total' => $total,
        ]);

        return UploadCharactersResponse::success(
            added: $unpacked->added,
            repeated: $unpacked->repeated,
            damaged: $unpacked->damaged,
            ignored: $unpacked->ignored,
            total: $total,
            message: $this->translator->trans('Characters uploaded successfully'),
        );
    }
}
