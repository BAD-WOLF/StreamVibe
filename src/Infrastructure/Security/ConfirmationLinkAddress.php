<?php

declare(strict_types = 1);

namespace App\Infrastructure\Security;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * O endereço que a assinatura do link de confirmação do email cobre: sempre o
 * mesmo, seguido dos parâmetros do link.
 *
 * O VerifyEmailBundle assina a URL que o gerador dele devolve. Com o router do
 * Symfony, ela levava o endereço e o idioma por onde a pessoa se cadastrou, e o
 * link só valia ali: quem se cadastrou pelo IP do WSL e abriu o email em
 * http://localhost, ou trocou o idioma da página, lia "link inválido". O que o
 * link prova está nos parâmetros: a conta, o email dela e até quando ele vale.
 *
 * Só o VerifyEmailHelper usa (config/services.yaml): fora do container, para
 * não virar o gerador de URLs da aplicação inteira.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 1.
 */
#[Exclude]
final class ConfirmationLinkAddress implements UrlGeneratorInterface
{
    /**
     * Nunca é aberto: o domínio .invalid é reservado para isso (RFC 2606).
     */
    private const string ADDRESS = 'https://streamvibe.invalid/verify-email';

    private RequestContext $context;

    public function __construct()
    {
        $this->context = new RequestContext();
    }

    /**
     * {@inheritDoc}
     *
     * @param array<mixed> $parameters
     */
    #[\Override]
    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        return self::ADDRESS.'?'.http_build_query($parameters);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function setContext(RequestContext $context): void
    {
        $this->context = $context;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function getContext(): RequestContext
    {
        return $this->context;
    }
}
