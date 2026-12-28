<?php

declare(strict_types = 1);

namespace App\Application\Setting\Shared;

use App\Application\Setting\DTO\Shared\Response\Model\SettingOverrideSummary;
use App\Application\Setting\DTO\Shared\Response\Model\SettingSource;
use App\Application\Setting\DTO\Shared\Response\Model\SettingSummary;
use App\Application\Setting\Port\EnvironmentReaderInterface;
use App\Application\Setting\Port\SettingCipherInterface;
use App\Application\Shared\Port\SecretMaskerInterface;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Service\SettingCatalog;
use App\Domain\Setting\ValueObject\SettingDefinition;
use App\Domain\Setting\ValueObject\SettingType;

/**
 * O que vale numa configuração e como ela aparece no painel do owner: o
 * override do banco (quando existe e abre) por cima das fontes do ambiente
 * (EnvironmentReaderInterface).
 *
 * Os segredos saem daqui sem o valor: só a impressão digital — e, num DSN,
 * o endereço com o usuário/senha trocados por *** (e o resto passado pelo
 * SecretMasker, que pega senha=..., token=... na query). O valor de
 * verdade só circula dentro da aplicação.
 *
 * Um override de uma configuração que não é sobrescrevível (o catálogo
 * mudou depois que ele foi gravado) é ignorado, como na configuração em
 * execução (SettingOverrideStore).
 *
 * As configurações do painel são as do catálogo e, depois delas, o resto
 * do que os arquivos .env e o cofre definem (SettingCatalog::unknown()):
 * o painel mostra tudo o que está no ambiente.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class SettingResolver
{
    /**
     * Usuário e senha de cada DSN do texto (vários num failover(...)). A
     * senha vai até o último @ antes do host — uma senha com @ sem escapar
     * não deixa pedaço para trás.
     */
    private const string DSN_CREDENTIALS = '~([a-z][a-z0-9+.-]*://)([^:/@?#\s()]*)(?::([^/?#\s()]*))?@~i';

    /**
     * @param \App\Domain\Setting\Service\SettingCatalog               $catalog
     * @param \App\Application\Setting\Port\EnvironmentReaderInterface $environment
     * @param \App\Application\Setting\Port\SettingCipherInterface     $cipher
     * @param \App\Application\Shared\Port\SecretMaskerInterface       $secretMasker
     */
    public function __construct(
        private SettingCatalog $catalog,
        private EnvironmentReaderInterface $environment,
        private SettingCipherInterface $cipher,
        private SecretMaskerInterface $secretMasker,
    ) {
    }

    /**
     * As configurações do painel: as do catálogo, na ordem dele, e depois as
     * outras variáveis do ambiente, por nome.
     *
     * @return list<\App\Domain\Setting\ValueObject\SettingDefinition>
     */
    public function definitions(): array
    {
        $definitions = $this->catalog->all();
        $known = array_map(static fn(SettingDefinition $definition): string => $definition->name, $definitions);
        $others = array_values(array_diff($this->environment->names(), $known));
        sort($others);

        foreach ($others as $name) {
            $definitions[] = $this->catalog->unknown($name);
        }

        return $definitions;
    }

    /**
     * A configuração com esse nome: a do catálogo, a de uma variável que só o
     * ambiente conhece (só leitura), ou null — não existe.
     *
     * @param string $name
     *
     * @return \App\Domain\Setting\ValueObject\SettingDefinition|null
     */
    public function definition(string $name): ?SettingDefinition
    {
        return $this->catalog->find($name)
            ?? (in_array($name, $this->environment->names(), true) ? $this->catalog->unknown($name) : null);
    }

    /**
     * A configuração como o painel a mostra.
     *
     * @param \App\Domain\Setting\ValueObject\SettingDefinition $definition
     * @param \App\Domain\Setting\Entity\SettingOverride|null   $override
     *
     * @return \App\Application\Setting\DTO\Shared\Response\Model\SettingSummary
     */
    public function summary(SettingDefinition $definition, ?SettingOverride $override): SettingSummary
    {
        return new SettingSummary(
            name: $definition->name,
            group: $definition->group->value,
            type: $definition->type->value,
            secret: $definition->secret,
            overridable: $definition->overridable,
            allowsEmpty: $definition->allowsEmpty,
            choices: $definition->choices,
            override: $definition->overridable && $override !== null ? $this->overrideSummary($definition, $override) : null,
            sources: array_map(
                fn(EnvironmentLayer $layer): SettingSource => new SettingSource(
                    origin: $layer->origin,
                    value: $this->display($definition, $layer->value),
                    fingerprint: $this->fingerprintOf($definition, $layer->value),
                    active: $layer->active,
                ),
                $this->environment->layers($definition->name),
            ),
        );
    }

    /**
     * O valor que vale: o override (quando a configuração é sobrescrevível
     * e ele existe) ou o da fonte ativa do ambiente; null = não definida.
     *
     * @param \App\Domain\Setting\ValueObject\SettingDefinition $definition
     * @param string|null                                       $override o override já decifrado
     *
     * @return string|null
     */
    public function value(SettingDefinition $definition, ?string $override): ?string
    {
        if ($definition->overridable && $override !== null) {
            return $override;
        }

        foreach ($this->environment->layers($definition->name) as $layer) {
            if ($layer->active) {
                return $layer->value;
            }
        }

        return null;
    }

    /**
     * O valor do override, decifrado quando é segredo; null = não abre.
     *
     * @param \App\Domain\Setting\Entity\SettingOverride $override
     *
     * @return string|null
     */
    public function overrideValue(SettingOverride $override): ?string
    {
        return $override->encrypted ? $this->cipher->decrypt($override->value) : $override->value;
    }

    /**
     * @param \App\Domain\Setting\ValueObject\SettingDefinition $definition
     * @param \App\Domain\Setting\Entity\SettingOverride        $override
     *
     * @return \App\Application\Setting\DTO\Shared\Response\Model\SettingOverrideSummary
     */
    private function overrideSummary(SettingDefinition $definition, SettingOverride $override): SettingOverrideSummary
    {
        $value = $this->overrideValue($override);

        return new SettingOverrideSummary(
            value: $this->display($definition, $value),
            fingerprint: $this->fingerprintOf($definition, $value),
            readable: $value !== null,
            updatedAt: $override->updatedAt,
            updatedBy: $override->updatedByEmail,
        );
    }

    /**
     * O valor como sai na API: inteiro quando não é segredo; num segredo,
     * "" (vazio não é segredo), o DSN mascarado ou null.
     *
     * @param \App\Domain\Setting\ValueObject\SettingDefinition $definition
     * @param string|null                                       $value
     *
     * @return string|null
     */
    private function display(SettingDefinition $definition, ?string $value): ?string
    {
        if ($value === null || $value === '' || !$definition->secret) {
            return $value;
        }

        if ($definition->type !== SettingType::Dsn) {
            return null;
        }

        $masked = preg_replace_callback(
            self::DSN_CREDENTIALS,
            static fn(array $dsn): string => match (true) {
                ($dsn[3] ?? '') !== '' => $dsn[1].$dsn[2].':***@',
                $dsn[2] !== '' => $dsn[1].'***@',
                default => $dsn[0],
            },
            $value,
        );

        return $this->secretMasker->mask($masked ?? '***');
    }

    /**
     * @param \App\Domain\Setting\ValueObject\SettingDefinition $definition
     * @param string|null                                       $value
     *
     * @return string|null
     */
    private function fingerprintOf(SettingDefinition $definition, ?string $value): ?string
    {
        return $definition->secret && $value !== null && $value !== '' ? $this->cipher->fingerprint($value) : null;
    }
}
