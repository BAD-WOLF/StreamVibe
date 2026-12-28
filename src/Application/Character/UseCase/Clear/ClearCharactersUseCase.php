<?php

declare(strict_types = 1);

namespace App\Application\Character\UseCase\Clear;

use App\Application\Admin\Shared\AuditTrail;
use App\Application\Character\DTO\Clear\Request\ClearCharactersRequest;
use App\Application\Character\DTO\Clear\Response\ClearCharactersResponse;
use App\Application\Character\Port\CharacterStoreInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserNotFoundException;
use App\Domain\User\Repository\UserRepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Apaga todas as personagens guardadas (DELETE /owner/characters, ROLE_OWNER).
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final readonly class ClearCharactersUseCase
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
     * @param \App\Application\Character\DTO\Clear\Request\ClearCharactersRequest $request
     *
     * @return \App\Application\Character\DTO\Clear\Response\ClearCharactersResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\UserNotFoundException
     * @throws \App\Domain\Exception\BusinessLogicException
     */
    public function execute(ClearCharactersRequest $request): ClearCharactersResponse
    {
        $this->requestValidator->validate($request, 'owner_clear_characters_request', ['actor' => $request->actorId]);
        $actor = $this->userRepository->findById($request->actorId) ?? throw UserNotFoundException::withId($request->actorId);

        if (!$this->store->writable()) {
            throw BusinessLogicException::readOnlyServer(
                $this->translator->trans('This server cannot save the characters: its disk is read-only or PHP has no zip extension'),
            );
        }

        $removed = $this->store->clear();
        $this->auditTrail->recordCharacters(AuditAction::CharactersCleared, $actor, ['removed' => $removed]);

        return ClearCharactersResponse::success(
            removed: $removed,
            message: $this->translator->trans('Characters removed successfully'),
        );
    }
}
