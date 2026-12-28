<?php

declare(strict_types = 1);

namespace App\Application\Setting\Port;

use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingValueViolation;
use SensitiveParameter;

/**
 * Porta para testar na prática um valor que já tem o formato certo, antes
 * de ele valer para todo mundo. A implementação é
 * Infrastructure\Setting\LiveSettingValueTester.
 *
 * NOTA (dez/2026): criada na revisão da fase 4. Um MAILER_DSN com o esquema
 * errado derrubava o cadastro e a troca de senha (500), e uma chave errada
 * do TMDB, todos os filmes.
 */
interface SettingValueTesterInterface
{
    /**
     * O que deu errado, ou null: funciona, a configuração não tem o que
     * testar, ou não dá para saber daqui.
     *
     * @param \App\Domain\Setting\ValueObject\SettingDefinition $definition
     * @param string                                             $value
     *
     * @return \App\Domain\Setting\ValueObject\SettingValueViolation|null
     */
    public function violation(SettingDefinition $definition, #[SensitiveParameter] string $value): ?SettingValueViolation;
}
