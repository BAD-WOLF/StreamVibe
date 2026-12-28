<?php

declare(strict_types=1);

namespace App\Tests\Psalm;

use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\RegistrationInterface;
use SimpleXMLElement;

/**
 * Ensina ao Psalm que o texto de uma consulta do Doctrine não pode levar o que
 * veio de fora (injeção de SQL):
 *
 *     ->where("user.email = '" . $email . "'")                    // TaintedSql
 *     ->where('user.email = :email')->setParameter('email', $email)  // certo
 *
 * NOTA (dez/2026): o plugin do Doctrine que vem com o Psalm só confere o SQL
 * escrito à mão (Connection), e não o do EntityManager e do QueryBuilder, que são
 * o que o projeto usa. No psalm.xml este vem depois daquele: os dois descrevem o
 * QueryBuilder, e vale o último.
 */
final class DoctrineQueriesPlugin implements PluginEntryPointInterface
{
    /**
     * @param \Psalm\Plugin\RegistrationInterface $registration
     * @param \SimpleXMLElement|null              $config
     *
     * @return void
     */
    #[\Override]
    public function __invoke(RegistrationInterface $registration, ?SimpleXMLElement $config = null): void
    {
        $registration->addStubFile(__DIR__ . '/doctrine-queries.phpstub');
    }
}
