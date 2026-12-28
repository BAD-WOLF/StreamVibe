<?php

declare(strict_types = 1);

namespace App\Application\Authentication\UseCase\Register;

use App\Application\Authentication\DTO\Register\Request\RegisterUserRequest;
use App\Application\Authentication\DTO\Register\Response\RegisterUserResponse;
use App\Application\Authentication\Port\AccountEmailQueueInterface;
use App\Application\Authentication\Port\AccountRequestLimiterInterface;
use App\Application\Authentication\Port\EmailVerificationInterface;
use App\Application\Authentication\Port\RefreshTokenRevokerInterface;
use App\Application\Shared\RequestValidator;
use App\Domain\Exception\UserAlreadyExistsException;
use App\Domain\User\Entity\User;
use App\Domain\User\Repository\UserRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Cadastro de usuário: cria a conta (não verificada) e manda o email de
 * confirmação.
 *
 * A resposta é a mesma para qualquer email: um "já existe uma conta" na tela
 * diria a qualquer pessoa quem tem conta aqui. O que muda vai só para a
 * caixa de entrada, que é de quem é dono do endereço:
 * - email novo: cria a conta e manda o link de confirmação;
 * - conta que ainda não confirmou: a senha passa a ser a deste cadastro, e
 *   o link vai de novo, sem criar outra;
 * - conta pronta: o aviso de que ela já existe.
 *
 * O tempo também é o mesmo: a senha é calculada em todos os casos (é a parte
 * lenta, de propósito) e o email sai depois da resposta.
 *
 * Uma conta só começa a valer quando alguém abre o link E digita a senha
 * (VerifyEmailUseCase). Quem cadastra o email de outra pessoa sabe a senha,
 * mas não recebe o link; quem recebe não sabe a senha, e escolhe outra pela
 * troca de senha.
 *
 * Erros, iguais para qualquer email: 400 (campos), 429 (pedidos demais) e 503
 * (o servidor de email não responde; nada é criado).
 *
 * NOTA (out/2026):
 * - O reenvio por flag (handleResendVerification(), ligado por
 *   RegisterUserRequest::$resendVerification) saiu: virou o
 *   ResendVerificationEmailUseCase.
 * - O email (template, assunto, remetente, rota do link) saiu daqui para
 *   o adaptador da EmailVerificationInterface; o UseCase não depende mais
 *   do EmailVerifier concreto nem do TemplatedEmail.
 *
 * NOTA (dez/2026): respondia 409 para o email de uma conta pronta e devolvia
 * o user_id das outras. A entidade não passa mais pelo validador: a conta já
 * foi procurada aqui, e o índice único do banco cuida do cadastro duplo. E uma
 * conta nova começa sem sessão nenhuma: a sessão guarda o email, e a de uma
 * conta apagada direto no banco valeria na nova.
 */
final readonly class RegisterUserUseCase
{
    /**
     * @param \App\Domain\User\Repository\UserRepositoryInterface                  $userRepository
     * @param \Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface $passwordHasher
     * @param \App\Application\Authentication\Port\EmailVerificationInterface      $emailVerification
     * @param \App\Application\Authentication\Port\AccountEmailQueueInterface      $emailQueue
     * @param \App\Application\Authentication\Port\AccountRequestLimiterInterface  $requestLimiter
     * @param \App\Application\Authentication\Port\RefreshTokenRevokerInterface    $refreshTokenRevoker
     * @param \App\Application\Shared\RequestValidator                             $requestValidator
     * @param \Psr\Log\LoggerInterface                                             $logger
     * @param \Symfony\Contracts\Translation\TranslatorInterface                   $translator
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
        private EmailVerificationInterface $emailVerification,
        private AccountEmailQueueInterface $emailQueue,
        private AccountRequestLimiterInterface $requestLimiter,
        private RefreshTokenRevokerInterface $refreshTokenRevoker,
        private RequestValidator $requestValidator,
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Authentication\DTO\Register\Request\RegisterUserRequest $request
     *
     * @return \App\Application\Authentication\DTO\Register\Response\RegisterUserResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\RateLimitExceededException
     * @throws \App\Domain\Exception\EmailDeliveryException
     */
    public function execute(RegisterUserRequest $request): RegisterUserResponse
    {
        $this->requestValidator->validate($request, 'register_user_request');
        $this->requestLimiter->attempt($request->email);
        $this->emailQueue->ensureAvailable();

        $user = $this->userRepository->findByEmail($request->email);
        $password = $this->passwordHasher->hashPassword($user ?? new User(), $request->password);

        if ($user === null) {
            $this->create($request->email, $password);
        } else {
            $this->repeat($user, $password);
        }

        return RegisterUserResponse::success(
            expiresIn: $this->emailVerification->linkLifetime(),
            message: $this->translator->trans('We sent an email to this address. Open it to continue.'),
        );
    }

    /**
     * @param string $email
     * @param string $password já em hash
     *
     * @return void
     */
    private function create(string $email, string $password): void
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword($password);
        $user->setIsVerified(false);

        try {
            $this->userRepository->save($user, flush: true);
        } catch (UserAlreadyExistsException) {
            // outro cadastro do mesmo email, no mesmo instante, já mandou o link
            return;
        }

        $this->refreshTokenRevoker->revokeAllFor($user);
        $this->logger->info('User registered', ['user_id' => $user->getId()]);

        $this->emailQueue->sendAfterResponse(function () use ($user): void {
            $this->emailVerification->sendConfirmationEmail($user);
        });
    }

    /**
     * O email já tem conta: quem fica sabendo é a caixa de entrada.
     *
     * @param \App\Domain\User\Entity\User $user
     * @param string                       $password já em hash
     *
     * @return void
     */
    private function repeat(User $user, string $password): void
    {
        $this->logger->info('Registration repeated for an existing account', [
            'user_id' => $user->getId(),
            'verified' => $user->isVerified(),
        ]);

        if ($user->isVerified()) {
            $this->emailQueue->sendAfterResponse(function () use ($user): void {
                $this->emailVerification->sendAccountExistsEmail($user);
            });

            return;
        }

        $user->setPassword($password);
        $this->userRepository->save($user, flush: true);

        $this->emailQueue->sendAfterResponse(function () use ($user): void {
            $this->emailVerification->sendConfirmationEmail($user, isResend: true);
        });
    }
}
