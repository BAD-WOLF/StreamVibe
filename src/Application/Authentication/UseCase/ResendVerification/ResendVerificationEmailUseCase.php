<?php

declare(strict_types = 1);

namespace App\Application\Authentication\UseCase\ResendVerification;

use App\Application\Authentication\DTO\ResendVerification\Request\ResendVerificationEmailRequest;
use App\Application\Authentication\DTO\ResendVerification\Response\ResendVerificationEmailResponse;
use App\Application\Authentication\Port\AccountEmailQueueInterface;
use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Application\Authentication\Port\EmailVerificationInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Reenvia o email de confirmação de uma conta ainda não verificada.
 *
 * A resposta é a mesma para qualquer email (ver o RegisterUserUseCase); o
 * que muda vai só para a caixa de entrada:
 * - conta que ainda não confirmou: o link de novo;
 * - conta pronta: o aviso de que ela já existe;
 * - nenhuma conta com o email: nada é mandado.
 *
 * NOTA (out/2026): UseCase próprio. Antes havia dois reenvios:
 * - POST /{_locale}/api/resend-verification, que chamava o
 *   RegisterUserUseCase com a flag resendVerification (e respondia 404
 *   para email desconhecido);
 * - POST /api/verify/email/resend (EmailVerificationController), que NÃO
 *   mandava email nenhum: gerava o link assinado e o devolvia na resposta
 *   HTTP — qualquer pessoa conseguia o link de verificação de qualquer
 *   conta não verificada e a "verificava" sem ter acesso ao email.
 * Ficou só o primeiro endereço, com este UseCase.
 *
 * NOTA (dez/2026): respondia 409 para uma conta pronta e dizia, no
 * email_sent, se havia conta. O dono do email também não recebia nada.
 */
final readonly class ResendVerificationEmailUseCase
{
    /**
     * @param \App\Domain\User\Repository\UserRepositoryInterface                 $userRepository
     * @param \App\Application\Authentication\Port\EmailVerificationInterface     $emailVerification
     * @param \App\Application\Authentication\Port\AccountEmailQueueInterface     $emailQueue
     * @param \App\Application\Authentication\Port\AccountRequestLimiterInterface $requestLimiter
     * @param \App\Application\Shared\RequestValidator                            $requestValidator
     * @param \Psr\Log\LoggerInterface                                            $logger
     * @param \Symfony\Contracts\Translation\TranslatorInterface                  $translator
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private EmailVerificationInterface $emailVerification,
        private AccountEmailQueueInterface $emailQueue,
        private AccountRequestLimiterInterface $requestLimiter,
        private RequestValidator $requestValidator,
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Authentication\DTO\ResendVerification\Request\ResendVerificationEmailRequest $request
     *
     * @return \App\Application\Authentication\DTO\ResendVerification\Response\ResendVerificationEmailResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\RateLimitExceededException
     * @throws \App\Domain\Exception\EmailDeliveryException
     */
    public function execute(
        ResendVerificationEmailRequest $request,
    ): ResendVerificationEmailResponse {
        $this->requestValidator->validate($request, 'resend_verification_request');
        $this->requestLimiter->attempt($request->email);
        $this->emailQueue->ensureAvailable();

        $user = $this->userRepository->findByEmail($request->email);

        if ($user === null) {
            $this->logger->info('Verification resend requested for an unknown email');
        } else {
            $this->emailQueue->sendAfterResponse(fn () => $this->send($user));
        }

        return ResendVerificationEmailResponse::success(
            expiresIn: $this->emailVerification->linkLifetime(),
            message: $this->translator->trans(
                'If an account with this email exists and is not verified, a verification email has been sent.',
            ),
        );
    }

    /**
     * @param \App\Domain\User\Entity\User $user
     *
     * @return void
     *
     * @throws \App\Domain\Exception\EmailDeliveryException
     */
    private function send(User $user): void
    {
        if ($user->isVerified()) {
            $this->emailVerification->sendAccountExistsEmail($user);
        } else {
            $this->emailVerification->sendConfirmationEmail($user, isResend: true);
        }

        $this->logger->info('Verification resend answered by email', [
            'user_id' => $user->getId(),
            'verified' => $user->isVerified(),
        ]);
    }
}
