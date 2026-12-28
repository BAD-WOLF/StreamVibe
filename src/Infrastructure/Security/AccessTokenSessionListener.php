<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Liga cada access token (JWT) à sessão de que ele saiu, pelo claim "sid":
 * - o JWT nasce no login e na renovação, e a sessão vem antes dele: o login
 *   abre uma (e encerra a que este navegador tinha, talvez de outra conta),
 *   e a renovação troca o refresh token da atual. O refresh token novo fica
 *   na requisição, para o RefreshTokenCookieListener pôr no cookie;
 * - em cada requisição, o JWT de uma sessão que já acabou é recusado (401), e o
 *   número da que vale fica na requisição (é como GET /me/sessions sabe qual é a de
 *   quem está pedindo).
 *
 * Com isso, encerrar uma sessão vale na hora: o logout, a troca de senha, o
 * admin que encerra as sessões de uma conta e o refresh token copiado. Custa
 * uma consulta pelo id por requisição, além da que já lê a conta.
 *
 * Um JWT sem o claim não tem sessão para conferir. Só a API assina os JWTs,
 * e o login e a renovação sempre o põem: sem ele são os que a própria
 * aplicação cria (os testes, o console).
 *
 * NOTA (dez/2026): criado na revisão da fase 2. Antes, o access token valia
 * até vencer (15 minutos), mesmo com a sessão encerrada.
 */
final readonly class AccessTokenSessionListener
{
    public const string CLAIM = 'sid';

    /**
     * Onde fica, na requisição, o número da sessão de quem está pedindo (sem ele, o
     * access token não é de uma sessão).
     */
    public const string REQUEST_ATTRIBUTE = '_session_id';

    private const string LOGIN_ROUTE = 'api_login_check';

    private const string REFRESH_ROUTE = 'gesdinet_jwt_refresh_token';

    /**
     * @param \App\Infrastructure\Security\RotatingRefreshTokenManager $sessions
     * @param \Symfony\Component\HttpFoundation\RequestStack           $requestStack
     * @param string                                                   $cookieName
     */
    public function __construct(
        private RotatingRefreshTokenManager $sessions,
        private RequestStack $requestStack,
        private string $cookieName,
    ) {
    }

    /**
     * @param \Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent $event
     *
     * @return void
     */
    #[AsEventListener(event: Events::JWT_CREATED)]
    public function onJwtCreated(JWTCreatedEvent $event): void
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null) {
            return;
        }

        $credentials = $this->credentialsFor($request, $event);

        if ($credentials === null) {
            return;
        }

        $request->attributes->set(SessionCredentials::class, $credentials);
        $event->setData([self::CLAIM => $credentials->sessionId] + $event->getData());
    }

    /**
     * @param \Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent $event
     *
     * @return void
     */
    #[AsEventListener(event: Events::JWT_DECODED)]
    public function onJwtDecoded(JWTDecodedEvent $event): void
    {
        $sessionId = $event->getPayload()[self::CLAIM] ?? null;

        if ($sessionId === null) {
            return;
        }

        if (!is_int($sessionId) || !$this->sessions->isOpen($sessionId)) {
            $event->markAsInvalid();

            return;
        }

        $this->requestStack->getCurrentRequest()?->attributes->set(self::REQUEST_ATTRIBUTE, $sessionId);
    }

    /**
     * A sessão do login ou da renovação que está criando o JWT; null em
     * qualquer outro lugar, ou se a sessão acabou no meio da renovação.
     *
     * @param \Symfony\Component\HttpFoundation\Request                      $request
     * @param \Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent $event
     *
     * @return \App\Infrastructure\Security\SessionCredentials|null
     */
    private function credentialsFor(Request $request, JWTCreatedEvent $event): ?SessionCredentials
    {
        $route = $request->attributes->get('_route');
        $presented = $request->cookies->getString($this->cookieName);

        if ($route === self::REFRESH_ROUTE) {
            return $this->sessions->rotate($presented, SessionClient::fromRequest($request));
        }

        if ($route !== self::LOGIN_ROUTE) {
            return null;
        }

        $this->sessions->close($presented);

        return $this->sessions->open($event->getUser(), SessionClient::fromRequest($request));
    }
}
