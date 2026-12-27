<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * O cookie do refresh token na resposta do login e da renovação:
 * - login: abre uma sessão e encerra a que este navegador tinha, talvez de
 *   outra conta;
 * - renovação: troca o token da sessão. Se ela acabou enquanto a renovação
 *   andava (um logout em outra aba), a resposta é 401: abrir outra aqui
 *   desfaria o logout.
 *
 * O token só vem do cookie e só volta nele, nunca no corpo.
 *
 * Fica no lugar do AttachRefreshTokenOnSuccessListener do gesdinet
 * (config/services.yaml), que apagava o token usado e criava outro. O nome,
 * os atributos e a validade do cookie são os da configuração do bundle
 * (config/packages/gesdinet_jwt_refresh_token.yaml).
 *
 * NOTA (dez/2026): criado com o RotatingRefreshTokenManager.
 */
final readonly class RefreshTokenCookieListener {
    private const string REFRESH_ROUTE = 'gesdinet_jwt_refresh_token';

    /**
     * @param \App\Infrastructure\Security\RotatingRefreshTokenManager                        $sessions
     * @param \Symfony\Component\HttpFoundation\RequestStack                                  $requestStack
     * @param \Psr\Clock\ClockInterface                                                       $clock
     * @param \Symfony\Contracts\Translation\TranslatorInterface                              $translator
     * @param string                                                                          $cookieName
     * @param array{path: string, domain: string|null, secure: bool, http_only: bool, same_site: 'lax'|'strict'|'none'} $cookieSettings
     * @param int                                                                             $ttl segundos
     */
    public function __construct(
        private RotatingRefreshTokenManager $sessions,
        private RequestStack $requestStack,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
        private string $cookieName,
        private array $cookieSettings,
        private int $ttl,
    ) {
    }

    /**
     * @param \Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent $event
     *
     * @return void
     */
    #[AsEventListener(event: Events::AUTHENTICATION_SUCCESS)]
    public function onAuthenticationSuccess(AuthenticationSuccessEvent $event): void {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null) {
            return;
        }

        $presented = $request->cookies->getString($this->cookieName);

        if ($request->attributes->get('_route') === self::REFRESH_ROUTE) {
            $token = $this->sessions->rotate($presented);
        } else {
            $this->sessions->close($presented);
            $token = $this->sessions->open($event->getUser());
        }

        if ($token === null) {
            $event->getResponse()->setStatusCode(Response::HTTP_UNAUTHORIZED);
            $event->setData([
                'code' => Response::HTTP_UNAUTHORIZED,
                'message' => $this->translator->trans('This session has ended.'),
            ]);

            return;
        }

        $event->getResponse()->headers->setCookie(new Cookie(
            $this->cookieName,
            $token,
            $this->clock->now()->getTimestamp() + $this->ttl,
            $this->cookieSettings['path'],
            $this->cookieSettings['domain'],
            $this->cookieSettings['secure'],
            $this->cookieSettings['http_only'],
            false,
            $this->cookieSettings['same_site'],
        ));
    }
}
