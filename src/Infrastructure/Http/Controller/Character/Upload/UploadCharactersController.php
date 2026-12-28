<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Character\Upload;

use App\Application\Character\DTO\Upload\Request\UploadCharactersRequest;
use App\Application\Character\UseCase\Upload\UploadCharactersUseCase;
use App\Domain\Exception\UserValidationException;
use App\Domain\User\Entity\User;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Controller for the characters of the front
 *
 * POST /{_locale}/api/owner/characters  (ROLE_OWNER)
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[AsController]
final class UploadCharactersController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Character\UseCase\Upload\UploadCharactersUseCase $uploadCharactersUseCase
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        private readonly UploadCharactersUseCase $uploadCharactersUseCase,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \Symfony\Component\HttpFoundation\Request $request
     * @param \App\Domain\User\Entity\User $owner o usuário do JWT
     *
     * @return \Symfony\Component\HttpFoundation\JsonResponse
     */
    public function __invoke(Request $request, #[CurrentUser] User $owner): JsonResponse
    {
        $response = $this->uploadCharactersUseCase->execute(
            new UploadCharactersRequest(
                actorId: (int) $owner->getId(),
                file: $this->receivedFile($request),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }

    /**
     * O caminho do arquivo recebido; null = não veio nenhum.
     *
     * Acima do limite do PHP (docker/php/uploads.ini) o arquivo chega com
     * erro, ou nem chega: quando é o corpo todo que passa do post_max_size,
     * o PHP o descarta e só o Content-Length conta que havia algo.
     *
     * @param \Symfony\Component\HttpFoundation\Request $request
     *
     * @return string|null
     */
    private function receivedFile(Request $request): ?string
    {
        $file = $request->files->get('file');
        $file = $file instanceof UploadedFile ? $file : null;
        $limit = UploadedFile::getMaxFilesize();

        if ($file?->isValid() ?? false) {
            return $file->getPathname();
        }

        if (
            in_array($file?->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || ($file === null && (int) $request->headers->get('Content-Length') > $limit)
        ) {
            throw UserValidationException::multipleValidationErrors([
                'file' => $this->translator->trans('This file is larger than the {limit} MB the server accepts', ['{limit}' => (string) intdiv((int) $limit, 1048576)]),
            ]);
        }

        return null;
    }
}
