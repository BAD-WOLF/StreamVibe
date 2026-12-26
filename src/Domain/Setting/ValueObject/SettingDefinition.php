<?php

declare(strict_types = 1);

namespace App\Domain\Setting\ValueObject;

/**
 * Uma variável de ambiente que o painel de configurações conhece
 * (SettingCatalog): o grupo, o formato, se é segredo e se o owner pode
 * sobrescrevê-la no banco.
 *
 * - secret: o valor nunca sai da API — só se está definido, de onde vem e
 *   uma impressão digital (para comparar ambientes); no banco, o override
 *   fica cifrado.
 * - overridable: o owner pode gravar um valor no banco, que vale por cima
 *   do .env, do vault e das variáveis do servidor. As outras (APP_SECRET,
 *   DATABASE_URL, as chaves do JWT…) só aparecem: o banco não pode guardar
 *   o que ele mesmo precisa para abrir, e o APP_SECRET é a chave que cifra
 *   os overrides.
 * - allowsEmpty: o valor vazio vale (ex.: SENTRY_DSN vazio desliga o Sentry).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class SettingDefinition {
    public const int MAX_LENGTH = 2000;

    /**
     * @param string        $name        o nome da variável de ambiente
     * @param SettingGroup  $group
     * @param SettingType   $type
     * @param bool          $secret
     * @param bool          $overridable
     * @param bool          $allowsEmpty
     * @param list<string>  $choices     os valores aceitos (SettingType::Choice)
     */
    public function __construct(
        public string $name,
        public SettingGroup $group,
        public SettingType $type,
        public bool $secret = false,
        public bool $overridable = false,
        public bool $allowsEmpty = false,
        public array $choices = [],
    ) {
    }

    /**
     * O valor como ele é gravado: sem espaços nas pontas, os booleanos como
     * true/false, as listas sem espaços nem itens vazios e os endereços sem
     * a barra do fim (quem os usa junta o caminho: dominio + "/verify...").
     *
     * @param string $value
     *
     * @return string
     */
    public function normalize(string $value): string {
        $value = trim($value);

        return match ($this->type) {
            SettingType::Boolean => match (strtolower($value)) {
                'true', '1', 'on', 'yes' => 'true',
                'false', '0', 'off', 'no' => 'false',
                default => $value,
            },
            SettingType::HostList, SettingType::OriginList => implode(',', $this->items($value)),
            SettingType::Url => rtrim($value, '/'),
            default => $value,
        };
    }

    /**
     * Por que o valor (já normalizado) não serve, ou null quando serve.
     *
     * @param string $value
     *
     * @return \App\Domain\Setting\ValueObject\SettingValueViolation|null
     */
    public function violation(string $value): ?SettingValueViolation {
        if (mb_strlen($value) > self::MAX_LENGTH) {
            return new SettingValueViolation('The value cannot be longer than {max} characters', ['{max}' => (string) self::MAX_LENGTH]);
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return new SettingValueViolation('The value must be a single line of text');
        }

        if ($value === '') {
            return $this->allowsEmpty ? null : new SettingValueViolation('The value cannot be empty');
        }

        return match ($this->type) {
            SettingType::Text => null,
            SettingType::Boolean => in_array($value, ['true', 'false'], true)
                ? null
                : new SettingValueViolation('Use true or false'),
            SettingType::Choice => in_array($value, $this->choices, true)
                ? null
                : new SettingValueViolation('Use one of: {choices}', ['{choices}' => implode(', ', $this->choices)]),
            SettingType::Url => self::isUrl($value)
                ? null
                : new SettingValueViolation('Use an address that starts with http:// or https://'),
            SettingType::Regex => $value === '*' || @preg_match('{' . $value . '}i', '') !== false
                ? null
                : new SettingValueViolation('Use a valid regular expression (without delimiters), or *'),
            SettingType::HostList => $this->hostListViolation($value),
            SettingType::OriginList => $this->originListViolation($value),
            SettingType::Dsn => self::isDsn($value)
                ? null
                : new SettingValueViolation('Use a DSN like scheme://user:password@host:port'),
        };
    }

    /**
     * Os itens de uma lista separada por vírgula, sem espaços e sem vazios.
     *
     * @param string $value
     *
     * @return list<string>
     */
    public function items(string $value): array {
        return array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn(string $item): bool => $item !== '',
        ));
    }

    /**
     * @param string $value
     *
     * @return \App\Domain\Setting\ValueObject\SettingValueViolation|null
     */
    private function hostListViolation(string $value): ?SettingValueViolation {
        $hosts = $this->items($value);

        if ($hosts === ['*']) {
            return null;
        }

        foreach ($hosts as $host) {
            if ($host === '*' || preg_match('/^\.?(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/i', $host) !== 1) {
                return new SettingValueViolation('Use host names separated by commas (.example.com covers the subdomains), or * alone');
            }
        }

        return null;
    }

    /**
     * @param string $value
     *
     * @return \App\Domain\Setting\ValueObject\SettingValueViolation|null
     */
    private function originListViolation(string $value): ?SettingValueViolation {
        foreach ($this->items($value) as $origin) {
            if (preg_match('#^https?://(\*\.)?[a-z0-9.-]+(:\d{1,5})?$#i', $origin) !== 1) {
                return new SettingValueViolation('Use origins like https://example.com, separated by commas');
            }
        }

        return null;
    }

    /**
     * esquema://..., ou vários dentro de failover(...) / roundrobin(...)
     * (a forma do Symfony Mailer para mais de um transporte).
     *
     * @param string $value
     *
     * @return bool
     */
    private static function isDsn(string $value): bool {
        if (preg_match('/^(?:failover|roundrobin)\((.+)\)$/i', $value, $group) === 1) {
            $dsns = preg_split('/\s+/', trim($group[1])) ?: [];

            return $dsns !== [] && array_filter($dsns, static fn(string $dsn): bool => !self::isDsn($dsn)) === [];
        }

        return preg_match('#^[a-z][a-z0-9+.-]*://\S+$#i', $value) === 1;
    }

    /**
     * http(s)://host[:porta][/caminho], com `{hostname}` valendo como host.
     *
     * @param string $value
     *
     * @return bool
     */
    private static function isUrl(string $value): bool {
        $url = str_replace('{hostname}', 'hostname.invalid', $value);
        $parts = parse_url($url);

        return is_array($parts)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['user'])
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
