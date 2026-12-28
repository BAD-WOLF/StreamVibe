<?php
declare(strict_types = 1);
namespace App\Domain\Authentication\Entity;

use DateTimeImmutable;
use Gesdinet\JWTRefreshTokenBundle\Model\AbstractRefreshToken as BaseRefreshToken;

/**
 * Uma sessão: uma linha da tabela refresh_tokens por navegador em que a
 * conta entrou, do login ao logout.
 *
 * O banco não guarda o refresh token. A linha tem o código da sessão
 * ($refreshToken: 32 caracteres, os mesmos do login ao logout) e o número da
 * troca ($generation). O token que vai no cookie leva os dois, assinados com
 * o APP_SECRET (App\Infrastructure\Security\RefreshTokenCodec): quem lê o
 * banco não consegue entrar na conta de ninguém.
 *
 * Cada renovação troca o token (generation + 1). O anterior ainda vale por
 * GRACE_SECONDS, e quem o apresenta recebe o mesmo token novo: é o caso de
 * várias abas renovando ao mesmo tempo e de um F5 antes de a resposta
 * chegar. Depois disso, um token já trocado é sinal de cópia, e a sessão
 * acaba (App\Infrastructure\Security\RotatingRefreshTokenManager).
 *
 * NOTA (out/2026): mapeamento do Doctrine movido para
 * src/Infrastructure/Persistence/Doctrine/Mapping/Authentication/RefreshToken.orm.xml,
 * junto com as outras entidades do Domain (mesma tabela refresh_tokens,
 * mesmas colunas e o mesmo repositório do gesdinet).
 *
 * NOTA (dez/2026): a linha passou a ser a sessão. Antes, cada renovação
 * apagava a linha e criava outra, com o token em claro: a segunda aba (ou o
 * F5) chegava com um token que já não existia e a pessoa caía no login, e um
 * token roubado e usado antes do dono não deixava rastro.
 *
 * NOTA (dez/2026): e guarda quando foi aberta e, do último uso, o IP e o
 * navegador, que o admin vê no detalhe da conta. Sai tudo junto com a linha,
 * quando a sessão acaba.
 */
final class RefreshToken extends BaseRefreshToken
{
    /**
     * Por quantos segundos o token anterior ainda vale depois de trocado.
     */
    public const int GRACE_SECONDS = 60;

    protected $id;

    protected $refreshToken;

    protected $username;

    protected $valid;

    /**
     * O número do token atual: 1 no login, mais 1 a cada renovação.
     */
    public private(set) int $generation = 1 {
        get => $this->generation;
    }

    /**
     * Quando o token foi trocado pela última vez; null antes da primeira renovação.
     */
    public private(set) ?DateTimeImmutable $rotatedAt = null {
        get => $this->rotatedAt;
    }

    /**
     * Quando a sessão foi aberta (o login).
     */
    public private(set) DateTimeImmutable $createdAt {
        get => $this->createdAt;
    }

    /**
     * O IP do último uso (o login ou a última renovação).
     */
    public private(set) ?string $ip = null {
        get => $this->ip;
    }

    /**
     * O navegador do último uso, como ele se apresenta (header User-Agent).
     */
    public private(set) ?string $userAgent = null {
        get => $this->userAgent;
    }

    /**
     * O Doctrine não chama o construtor ao carregar uma sessão do banco.
     */
    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * Registra o login que abriu a sessão.
     *
     * @param \DateTimeImmutable $at
     * @param string|null        $ip
     * @param string|null        $userAgent
     *
     * @return static
     */
    public function openedBy(DateTimeImmutable $at, ?string $ip, ?string $userAgent): static
    {
        $this->createdAt = $at;
        $this->ip = $ip;
        $this->userAgent = $userAgent;

        return $this;
    }

    /**
     * A última renovação ou, antes dela, o login. O navegador renova a
     * sessão a cada 15 minutos de uso, no máximo.
     *
     * @return \DateTimeImmutable
     */
    public function lastUsedAt(): DateTimeImmutable
    {
        return $this->rotatedAt ?? $this->createdAt;
    }

    /**
     * Até quando ela vale, se não for renovada antes. Sem prazo (ainda não
     * gravada), já acabou.
     *
     * @return \DateTimeImmutable
     */
    public function expiresAt(): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->valid ?? $this->createdAt);
    }

    /**
     * @return int|null
     */
    #[\Override]
    public function getId(): ?int
    {
        return $this->id === null ? null : (int) $this->id;
    }

    /**
     * O token foi trocado há pouco (o anterior ainda vale)?
     *
     * @param \DateTimeImmutable $now
     *
     * @return bool
     */
    public function wasJustRotated(DateTimeImmutable $now): bool
    {
        return $this->rotatedAt !== null
            && $now->getTimestamp() - $this->rotatedAt->getTimestamp() <= self::GRACE_SECONDS;
    }
}
