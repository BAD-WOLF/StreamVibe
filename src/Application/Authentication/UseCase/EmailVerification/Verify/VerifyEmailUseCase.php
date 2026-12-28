<?php

declare(strict_types = 1);

namespace App\Application\Authentication\UseCase\EmailVerification\Verify;

use App\Application\Authentication\DTO\EmailVerification\Verify\Request\VerifyEmailRequest;
use App\Application\Authentication\DTO\EmailVerification\Verify\Response\VerifyEmailResponse;
use App\Application\Authentication\Port\EmailVerificationInterface;
use App\Application\Shared\Port\PasswordConfirmationInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\InvalidVerificationLinkException;
use App\Domain\User\Repository\UserRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Verifica o email a partir do link assinado que o usuário recebeu e da
 * senha que ele criou no cadastro.
 *
 * - link válido e senha certa: marca a conta como verificada (200,
 *   already_verified false);
 * - conta já verificada: 200 com already_verified true, sem conferir a senha
 *   (nada muda);
 * - senha errada: 400 no campo da senha; tentativas demais, 429;
 * - link inválido, expirado, de outro usuário ou de uma conta que não
 *   existe: 400 (InvalidVerificationLinkException).
 *
 * O link prova que a pessoa é dona do email; a senha, que foi ela quem se
 * cadastrou. Só com o link, quem cadastrasse o email de outra pessoa ficaria
 * com a conta no dia em que ela clicasse.
 *
 * O link é conferido antes de qualquer coisa sobre a conta: sem um
 * autêntico, a resposta é a mesma exista ela ou não.
 *
 * NOTA (out/2026): a lógica estava no EmailVerificationController
 * (buscar o usuário, validar o link, salvar), com um catch (Exception)
 * que respondia 500 com a mensagem crua e um JSON de erro próprio para
 * link inválido. Agora é UseCase, e os erros saem pelo ExceptionListener
 * no formato padrão.
 *
 * NOTA (dez/2026): entrou a senha. E respondia 404 para uma conta que não
 * existe e "já confirmada" sem conferir o link: bastava o número dela.
 */
final readonly class VerifyEmailUseCase
{
    /**
     * @param \App\Domain\User\Repository\UserRepositoryInterface             $userRepository
     * @param \App\Application\Authentication\Port\EmailVerificationInterface $emailVerification
     * @param \App\Application\Shared\Port\PasswordConfirmationInterface      $passwordConfirmation
     * @param \App\Application\Shared\RequestValidator                        $requestValidator
     * @param \Psr\Log\LoggerInterface                                        $logger
     * @param \Symfony\Contracts\Translation\TranslatorInterface              $translator
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private EmailVerificationInterface $emailVerification,
        private PasswordConfirmationInterface $passwordConfirmation,
        private RequestValidator $requestValidator,
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Authentication\DTO\EmailVerification\Verify\Request\VerifyEmailRequest $request
     *
     * @return \App\Application\Authentication\DTO\EmailVerification\Verify\Response\VerifyEmailResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\BusinessLogicException
     * @throws \App\Domain\Exception\InvalidVerificationLinkException
     */
    public function execute(VerifyEmailRequest $request): VerifyEmailResponse
    {
        $this->requestValidator->validate(
            $request,
            'verify_email_request',
            ['user_id' => $request->userId],
        );

        $user = $this->userRepository->findById($request->userId)
            ?? throw InvalidVerificationLinkException::unknownAccount($request->userId);

        try {
            $this->emailVerification->validateLink($request->signedUrl, $user);
        } catch (InvalidVerificationLinkException $exception) {
            // um link nosso que venceu ainda serve para dizer que a conta já está pronta
            if (!$exception->isExpired() || !$user->isVerified()) {
                throw $exception;
            }
        }

        if ($user->isVerified()) {
            return VerifyEmailResponse::success(
                alreadyVerified: true,
                message: $this->translator->trans('Email is already verified'),
            );
        }

        $this->passwordConfirmation->confirm($user, $request->password, $request->ip);

        $user->setIsVerified(true);
        $this->userRepository->save($user, flush: true);

        $this->logger->info('Email verified', ['user_id' => $request->userId]);

        return VerifyEmailResponse::success(
            alreadyVerified: false,
            message: $this->translator->trans('Email verified successfully'),
        );
    }
}
