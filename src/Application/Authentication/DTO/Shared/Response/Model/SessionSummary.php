<?php

declare(strict_types = 1);

namespace App\Application\Authentication\DTO\Shared\Response\Model;

use App\Domain\Authentication\Entity\RefreshToken;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Uma sessão, no detalhe da conta (`data.sessions` de GET /admin/users/{userId}) e na
 * lista da própria pessoa (GET /me/sessions):
 *
 *     {"id": 9, "created_at": "2026-12-27T12:00:00+00:00", "last_used_at": "2026-12-27T15:10:00+00:00",
 *      "expires_at": "2027-01-26T15:10:00+00:00", "ip": "203.0.113.10",
 *      "user_agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) ... Chrome/143.0.0.0 Safari/537.36"}
 *
 * - created_at: o login;
 * - last_used_at: a última renovação (ou o login). O navegador renova a cada
 *   15 minutos de uso, no máximo;
 * - ip / user_agent: os do último uso; null quando não vieram. O user_agent
 *   é o que o navegador diz de si.
 *
 * NOTA (dez/2026): criada na revisão da fase 2.
 */
final class SessionSummary
{
    /**
     * @param int                $id
     * @param \DateTimeImmutable $createdAt
     * @param \DateTimeImmutable $lastUsedAt
     * @param \DateTimeImmutable $expiresAt
     * @param string|null        $ip
     * @param string|null        $userAgent
     */
    public function __construct(
        public private(set) int $id {
            /**
             * @return int
             */ get => $this->id;
        },
        #[SerializedName('created_at')]
        public private(set) DateTimeImmutable $createdAt {
            /**
             * @return \DateTimeImmutable
             */ get => $this->createdAt;
        },
        #[SerializedName('last_used_at')]
        public private(set) DateTimeImmutable $lastUsedAt {
            /**
             * @return \DateTimeImmutable
             */ get => $this->lastUsedAt;
        },
        #[SerializedName('expires_at')]
        public private(set) DateTimeImmutable $expiresAt {
            /**
             * @return \DateTimeImmutable
             */ get => $this->expiresAt;
        },
        public private(set) ?string $ip {
            /**
             * @return string|null
             */ get => $this->ip;
        },
        #[SerializedName('user_agent')]
        public private(set) ?string $userAgent {
            /**
             * @return string|null
             */ get => $this->userAgent;
        },
    ) {
    }

    /**
     * @param \App\Domain\Authentication\Entity\RefreshToken $session
     *
     * @return self
     */
    public static function of(RefreshToken $session): self
    {
        return new self(
            id: (int) $session->getId(),
            createdAt: $session->createdAt,
            lastUsedAt: $session->lastUsedAt(),
            expiresAt: $session->expiresAt(),
            ip: $session->ip,
            userAgent: $session->userAgent,
        );
    }
}
