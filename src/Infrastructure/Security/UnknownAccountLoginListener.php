<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Domain\User\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Faz o login de um email sem conta demorar o mesmo que o de uma conta com a
 * senha errada.
 *
 * A resposta das duas já era igual (401, "Invalid credentials."), mas a
 * senha só é conferida quando a conta existe, e conferir é lento de
 * propósito: 656 ms contra 74 ms. Dava para saber quais emails têm conta só
 * medindo. Aqui, sem conta, é calculado um hash à toa, com o mesmo algoritmo
 * e o mesmo custo das senhas de verdade.
 *
 * NOTA (dez/2026): criado na revisão da fase 1.
 */
final readonly class UnknownAccountLoginListener
{
    private const string LOGIN_FIREWALL_DISPATCHER = 'security.event_dispatcher.login';

    /**
     * @param \Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface $hasherFactory
     */
    public function __construct(
        private PasswordHasherFactoryInterface $hasherFactory,
    ) {
    }

    /**
     * O Symfony troca o UserNotFoundException por um BadCredentialsException
     * antes do evento; o original fica como a causa dele.
     *
     * @param \Symfony\Component\Security\Http\Event\LoginFailureEvent $event
     *
     * @return void
     */
    #[AsEventListener(event: LoginFailureEvent::class, dispatcher: self::LOGIN_FIREWALL_DISPATCHER)]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if ($event->getException()->getPrevious() instanceof UserNotFoundException) {
            $this->hasherFactory->getPasswordHasher(User::class)->hash('streamvibe');
        }
    }
}
