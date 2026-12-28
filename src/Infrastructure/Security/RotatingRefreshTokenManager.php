<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use App\Domain\Authentication\Entity\RefreshToken;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * As sessões no banco: abre uma no login, troca o token dela a cada
 * renovação e encerra a que recebe um token copiado.
 *
 * Decora o RefreshTokenManager do gesdinet (config/services.yaml): a
 * renovação, o logout e os comandos do bundle procuram o token por aqui
 * (get()), e o resto (gravar, apagar) segue com ele.
 *
 * Um token já trocado que aparece depois do prazo (RefreshToken::GRACE_SECONDS)
 * quer dizer que duas pessoas têm o cookie: o dono e quem o copiou. Não dá
 * para saber qual das duas é esta, então a sessão acaba para as duas, e o
 * dono entra de novo com a senha. Dentro do prazo, um token de duas trocas
 * atrás pode ser só um pedido atrasado (vários F5 seguidos): é recusado, e a
 * sessão continua.
 *
 * NOTA (dez/2026): criado para a sessão aguentar várias abas e o F5, e para
 * perceber um token copiado.
 */
final readonly class RotatingRefreshTokenManager implements RefreshTokenManagerInterface
{
    /**
     * @param \Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface $inner
     * @param \Doctrine\ORM\EntityManagerInterface                               $entityManager
     * @param \App\Infrastructure\Security\RefreshTokenCodec                     $codec
     * @param \Psr\Clock\ClockInterface                                          $clock
     * @param \Psr\Log\LoggerInterface                                           $logger
     * @param int                                                                $ttl segundos (gesdinet_jwt_refresh_token.ttl)
     */
    public function __construct(
        private RefreshTokenManagerInterface $inner,
        private EntityManagerInterface $entityManager,
        private RefreshTokenCodec $codec,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private int $ttl,
    ) {
    }

    /**
     * A sessão de um token que ainda vale: o atual, ou o anterior dentro do
     * prazo. Um token mais velho é recusado e, passado o prazo, encerra a
     * sessão dele.
     *
     * @param string $refreshToken
     *
     * @return \App\Domain\Authentication\Entity\RefreshToken|null
     */
    #[\Override]
    public function get($refreshToken): ?RefreshToken
    {
        $token = $this->codec->read($refreshToken);
        $session = $this->sessionOf($token);

        if ($token === null || $session === null || $token->generation === $session->generation) {
            return $session;
        }

        $justRotated = $session->wasJustRotated($this->clock->now());

        if ($justRotated && $token->generation === $session->generation - 1) {
            return $session;
        }

        if (!$justRotated) {
            $this->inner->delete($session);
        }

        $this->logger->warning('Replaced refresh token used again', [
            'username' => $session->getUsername(),
            'session_closed' => !$justRotated,
        ]);

        return null;
    }

    /**
     * Abre uma sessão, com o primeiro token dela. As sessões vencidas da
     * conta saem do banco.
     *
     * @param \Symfony\Component\Security\Core\User\UserInterface $user
     * @param \App\Infrastructure\Security\SessionClient           $client
     *
     * @return \App\Infrastructure\Security\SessionCredentials
     */
    public function open(UserInterface $user, SessionClient $client): SessionCredentials
    {
        $this->deleteExpiredOf($user);

        $code = $this->codec->newSessionCode();
        /** @var \App\Domain\Authentication\Entity\RefreshToken $session */
        $session = RefreshToken::createForUserWithTtl($code, $user, $this->ttl);
        $session->openedBy($this->clock->now(), $client->ip, $client->userAgent);
        $this->inner->save($session);

        return new SessionCredentials((int) $session->getId(), $this->codec->write($code, $session->generation));
    }

    /**
     * A sessão ainda está aberta?
     *
     * @param int $sessionId
     *
     * @return bool
     */
    public function isOpen(int $sessionId): bool
    {
        return $this->inDatabase('session.id', $sessionId)
            ->andWhere('session.valid > :now')
            ->setParameter('now', DateTime::createFromImmutable($this->clock->now()))
            ->getQuery()
            ->getSingleColumnResult() !== [];
    }

    /**
     * Troca o token de uma sessão e devolve o novo; null se ela acabou no
     * meio do caminho (um logout em outra aba).
     *
     * O UPDATE só vale para quem chega com o token atual: de duas
     * requisições com o mesmo token, uma troca e a outra encontra a troca
     * feita. As duas respondem com o mesmo token novo.
     *
     * @param string                                         $refreshToken o que veio no cookie
     * @param \App\Infrastructure\Security\SessionClient     $client
     *
     * @return \App\Infrastructure\Security\SessionCredentials|null
     */
    public function rotate(#[\SensitiveParameter] string $refreshToken, SessionClient $client): ?SessionCredentials
    {
        $session = $this->get($refreshToken);

        if ($session === null) {
            return null;
        }

        $now = $this->clock->now();

        $this->entityManager
            ->createQueryBuilder()
            ->update(RefreshToken::class, 'session')
            ->set('session.generation', 'session.generation + 1')
            ->set('session.rotatedAt', ':now')
            ->set('session.valid', ':valid')
            ->set('session.ip', ':ip')
            ->set('session.userAgent', ':userAgent')
            ->where('session.id = :id')
            ->andWhere('session.generation = :generation')
            ->setParameter('now', $now)
            ->setParameter('valid', DateTime::createFromImmutable($now->modify("+{$this->ttl} seconds")))
            ->setParameter('ip', $client->ip)
            ->setParameter('userAgent', $client->userAgent)
            ->setParameter('id', $session->getId())
            ->setParameter('generation', $this->codec->read($refreshToken)?->generation)
            ->getQuery()
            ->execute();

        $generation = $this->inDatabase('session.generation', (int) $session->getId())
            ->getQuery()
            ->getSingleColumnResult()[0] ?? null;

        return is_numeric($generation)
            ? new SessionCredentials(
                (int) $session->getId(),
                $this->codec->write((string) $session->getRefreshToken(), (int) $generation),
            )
            : null;
    }

    /**
     * Encerra a sessão de um token, seja ele o atual ou um já trocado.
     *
     * @param string $refreshToken
     *
     * @return void
     */
    public function close(#[\SensitiveParameter] string $refreshToken): void
    {
        $session = $this->sessionOf($this->codec->read($refreshToken));

        if ($session !== null) {
            $this->inner->delete($session);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @psalm-suppress DeprecatedMethod a interface do bundle ainda pede o método
     */
    #[\Override]
    public function create(): RefreshTokenInterface
    {
        return $this->inner->create();
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function getLastFromUsername($username): ?RefreshTokenInterface
    {
        return $this->inner->getLastFromUsername($username);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function save(RefreshTokenInterface $refreshToken): void
    {
        $this->inner->save($refreshToken);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function delete(RefreshTokenInterface $refreshToken): void
    {
        $this->inner->delete($refreshToken);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function revokeAllInvalid($datetime = null): array
    {
        return $this->inner->revokeAllInvalid($datetime);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function getClass(): string
    {
        return $this->inner->getClass();
    }

    /**
     * Um campo da sessão como está no banco, e não na cópia que o Doctrine já
     * leu nesta requisição.
     *
     * @param string $field
     * @param int    $sessionId
     *
     * @return \Doctrine\ORM\QueryBuilder
     */
    private function inDatabase(string $field, int $sessionId): QueryBuilder
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select($field)
            ->from(RefreshToken::class, 'session')
            ->where('session.id = :id')
            ->setParameter('id', $sessionId);
    }

    /**
     * @param \App\Infrastructure\Security\SessionToken|null $token
     *
     * @return \App\Domain\Authentication\Entity\RefreshToken|null
     */
    private function sessionOf(?SessionToken $token): ?RefreshToken
    {
        $session = $token === null ? null : $this->inner->get($token->sessionCode);

        return $session instanceof RefreshToken ? $session : null;
    }

    /**
     * @param \Symfony\Component\Security\Core\User\UserInterface $user
     *
     * @return void
     */
    private function deleteExpiredOf(UserInterface $user): void
    {
        $this->entityManager
            ->createQueryBuilder()
            ->delete(RefreshToken::class, 'session')
            ->where('session.username = :username')
            ->andWhere('session.valid < :now')
            ->setParameter('username', $user->getUserIdentifier())
            ->setParameter('now', DateTime::createFromImmutable($this->clock->now()))
            ->getQuery()
            ->execute();
    }
}
