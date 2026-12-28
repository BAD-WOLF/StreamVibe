<?php

declare(strict_types = 1);

namespace App\Application\Authentication\UseCase\EmailVerification\ValidateLink;

use App\Application\Authentication\DTO\EmailVerification\ValidateLink\Request\ValidateEmailVerificationLinkRequest;
use App\Application\Authentication\DTO\EmailVerification\ValidateLink\Response\ValidateEmailVerificationLinkResponse;
use App\Application\Authentication\Port\EmailVerificationInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\InvalidVerificationLinkException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Confere um link de verificação SEM verificar o email (para o cliente
 * mostrar "link válido / expirado" antes de confirmar).
 *
 * Link inválido não é erro aqui: responde 200 com valid=false. O link é
 * conferido antes de qualquer coisa sobre a conta: sem um autêntico, a
 * resposta é a mesma exista ela ou não.
 *
 * NOTA (out/2026): saiu do EmailVerificationController
 * (validateVerificationToken()). Os erros de parâmetro (400) e usuário
 * inexistente (404) saem pelo ExceptionListener — antes os dois caíam no
 * catch (Exception) do controller e viravam 500. E a resposta deixou de
 * ser sempre valid=false: o controller antigo conferia a URL da própria
 * consulta (/verify/email/validate), não a do link assinado; o
 * ValidateEmailVerificationLinkController agora monta a URL do link.
 *
 * NOTA (dez/2026): respondia 404 para uma conta que não existe e "já
 * confirmada" sem conferir o link: bastava o número dela.
 */
final readonly class ValidateEmailVerificationLinkUseCase
{
    /**
     * @param \App\Domain\User\Repository\UserRepositoryInterface             $userRepository
     * @param \App\Application\Authentication\Port\EmailVerificationInterface $emailVerification
     * @param \App\Application\Shared\RequestValidator                        $requestValidator
     * @param \Symfony\Contracts\Translation\TranslatorInterface              $translator
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private EmailVerificationInterface $emailVerification,
        private RequestValidator $requestValidator,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Authentication\DTO\EmailVerification\ValidateLink\Request\ValidateEmailVerificationLinkRequest $request
     *
     * @return \App\Application\Authentication\DTO\EmailVerification\ValidateLink\Response\ValidateEmailVerificationLinkResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     */
    public function execute(
        ValidateEmailVerificationLinkRequest $request,
    ): ValidateEmailVerificationLinkResponse {
        $this->requestValidator->validate(
            $request,
            'validate_email_verification_link_request',
            ['user_id' => $request->userId],
        );

        $user = $this->userRepository->findById($request->userId);

        if ($user === null || !$this->accepts($request->signedUrl, $user)) {
            return ValidateEmailVerificationLinkResponse::refused(
                $this->translator->trans('Verification token is invalid or expired'),
            );
        }

        return ValidateEmailVerificationLinkResponse::accepted(
            email: (string) $user->getEmail(),
            alreadyVerified: $user->isVerified(),
            message: $this->translator->trans(
                $user->isVerified() ? 'Email is already verified' : 'Verification token is valid',
            ),
        );
    }

    /**
     * O link vale; ou venceu, mas é de uma conta que já está pronta (e aí ele
     * só serve para dizer isso).
     *
     * @param string                       $signedUrl
     * @param \App\Domain\User\Entity\User $user
     *
     * @return bool
     */
    private function accepts(string $signedUrl, User $user): bool
    {
        try {
            $this->emailVerification->validateLink($signedUrl, $user);
        } catch (InvalidVerificationLinkException $exception) {
            return $exception->isExpired() && $user->isVerified();
        }

        return true;
    }
}
