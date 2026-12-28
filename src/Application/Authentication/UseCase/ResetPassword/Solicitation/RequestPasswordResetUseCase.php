<?php

declare(strict_types = 1);

namespace App\Application\Authentication\UseCase\ResetPassword\Solicitation;

use App\Application\Authentication\DTO\ResetPassword\Solicitation\Request\RequestPasswordResetRequest;
use App\Application\Authentication\DTO\ResetPassword\Solicitation\Response\RequestPasswordResetResponse;
use App\Application\Authentication\Port\AccountEmailQueueInterface;
use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Application\Authentication\Port\PasswordResetInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Authentication\Repository\ResetPasswordSolicitationRepositoryInterface;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Pedido de troca de senha (POST /reset-password): manda o link por
 * email.
 *
 * A resposta é a mesma para qualquer email (ver o RegisterUserUseCase). Com
 * conta, mesmo uma que ainda não confirmou o email, o link sai depois dela:
 * quem abre o link mostra que a caixa de entrada é sua, e a troca confirma o
 * email junto (ConfirmPasswordResetUseCase). Sem conta, nada é mandado.
 *
 * Cada pedido manda um link novo, e os anteriores valem até vencer ou até um
 * deles ser usado: quem perdeu o email pede outro na hora.
 *
 * NOTA (out/2026): era o execute() do ResetUserPasswordUseCase, que
 * também tinha checkStatus(), cancel() e getUserActiveRequests() — cada
 * um virou um UseCase (Solicitation, CheckStatus, Cancel, UserRequests),
 * e entrou o Confirm (definir a senha nova), que não existia.
 *
 * NOTA (dez/2026): respondia 403 para conta sem confirmar, e "já existe um
 * link" (com a validade dele) no segundo pedido da mesma hora. As duas só
 * apareciam quando havia conta. O limite agora é o
 * AccountRequestLimiterInterface, com conta ou sem.
 */
final readonly class RequestPasswordResetUseCase
{
    /**
     * @param \App\Domain\User\Repository\UserRepositoryInterface                                $userRepository
     * @param \App\Domain\Authentication\Repository\ResetPasswordSolicitationRepositoryInterface $resetRequestRepository
     * @param \App\Application\Authentication\Port\PasswordResetInterface                        $passwordReset
     * @param \App\Application\Authentication\Port\AccountEmailQueueInterface                    $emailQueue
     * @param \App\Application\Authentication\Port\AccountRequestLimiterInterface                $requestLimiter
     * @param \App\Application\Shared\RequestValidator                                           $requestValidator
     * @param \Psr\Log\LoggerInterface                                                           $logger
     * @param \Symfony\Contracts\Translation\TranslatorInterface                                 $translator
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private ResetPasswordSolicitationRepositoryInterface $resetRequestRepository,
        private PasswordResetInterface $passwordReset,
        private AccountEmailQueueInterface $emailQueue,
        private AccountRequestLimiterInterface $requestLimiter,
        private RequestValidator $requestValidator,
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Authentication\DTO\ResetPassword\Solicitation\Request\RequestPasswordResetRequest $request
     *
     * @return \App\Application\Authentication\DTO\ResetPassword\Solicitation\Response\RequestPasswordResetResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\RateLimitExceededException
     * @throws \App\Domain\Exception\EmailDeliveryException
     */
    public function execute(
        RequestPasswordResetRequest $request,
    ): RequestPasswordResetResponse {
        $this->requestValidator->validate($request, 'request_password_reset_request');
        $this->requestLimiter->attempt($request->email);
        $this->emailQueue->ensureAvailable();

        $user = $this->userRepository->findByEmail($request->email);

        if ($user === null) {
            $this->logger->info('Password reset requested for an unknown email');
        } else {
            $this->emailQueue->sendAfterResponse(fn () => $this->sendLink($user));
        }

        return RequestPasswordResetResponse::success(
            expiresIn: $this->passwordReset->linkLifetime(),
            message: $this->translator->trans(
                'If an account with this email exists, a password reset link has been sent.',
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
    private function sendLink(User $user): void
    {
        $this->resetRequestRepository->removeExpiredRequestsFor($user);
        $this->passwordReset->sendResetEmail($user, $this->passwordReset->generateToken($user));

        $this->logger->info('Password reset link sent', ['user_id' => $user->getId()]);
    }
}
