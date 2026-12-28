<?php

declare(strict_types = 1);

namespace App\Infrastructure\Setting;

use App\Application\Setting\Port\SettingCipherInterface;
use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Domain\Setting\Service\SettingCatalog;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * Implementação da SettingOverrideCacheInterface: os overrides como a
 * configuração em execução os vê (SettingEnvVarProcessor e
 * LogLevelOverrideListener).
 *
 * - Lê a tabela pela conexão (DBAL), e não pelo EntityManager: roda no meio
 *   da resolução das variáveis de ambiente, quando outros serviços ainda
 *   estão nascendo, e o EntityManager depende de muito mais coisa.
 * - Guarda as linhas (ainda cifradas) no pool cache.app_settings
 *   (config/packages/cache.yaml): um minuto, ou até um override ser gravado
 *   ou removido (clear()). Decifra uma vez por requisição.
 * - Nunca derruba a requisição: sem banco, sem a tabela (antes da
 *   migration) ou sem a chave, fica sem overrides e vale o ambiente. Só o
 *   que o banco respondeu vai para o cache. A tabela é conferida antes do
 *   SELECT: no PostgreSQL um erro dentro de uma transação aberta (a de uma
 *   migration, por exemplo) a invalida inteira.
 * - Consultas que nascem durante a leitura (o log da própria consulta)
 *   recebem "sem override" em vez de entrar de novo.
 * - Só valem as configurações sobrescrevíveis do catálogo.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingOverrideStore implements SettingOverrideCacheInterface, ResetInterface
{
    private const string CACHE_KEY = 'setting_overrides';

    private const string TABLE = 'setting_override';

    /**
     * Os overrides desta requisição, decifrados (nome => valor).
     *
     * @var array<string, string>|null
     */
    private ?array $values = null;

    private bool $loading = false;

    /**
     * @param \Doctrine\Persistence\ManagerRegistry                $doctrine
     * @param \Psr\Cache\CacheItemPoolInterface                    $cache    cache.app_settings
     * @param \App\Application\Setting\Port\SettingCipherInterface $cipher
     * @param \App\Domain\Setting\Service\SettingCatalog           $catalog
     */
    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly CacheItemPoolInterface $cache,
        private readonly SettingCipherInterface $cipher,
        private readonly SettingCatalog $catalog,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function value(string $name): ?string
    {
        if ($this->loading) {
            return null;
        }

        $this->values ??= $this->load();

        return $this->values[$name] ?? null;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function clear(): void
    {
        $this->values = null;
        $this->cache->deleteItem(self::CACHE_KEY);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function reset(): void
    {
        $this->values = null;
    }

    /**
     * @return array<string, string>
     */
    private function load(): array
    {
        $this->loading = true;

        try {
            $rows = $this->rows();
        } finally {
            $this->loading = false;
        }

        $values = [];

        foreach ($rows as $name => [$value, $encrypted]) {
            if ($this->catalog->find($name)?->overridable !== true) {
                continue;
            }

            $plain = $encrypted ? $this->cipher->decrypt($value) : $value;

            if ($plain !== null) {
                $values[$name] = $plain;
            }
        }

        return $values;
    }

    /**
     * As linhas da tabela (nome => [valor, cifrado]), do cache ou do banco.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    private function rows(): array
    {
        try {
            $item = $this->cache->getItem(self::CACHE_KEY);

            if ($item->isHit() && is_array($cached = $item->get())) {
                /** @var array<string, array{0: string, 1: bool}> $cached */
                return $cached;
            }
        } catch (Throwable) {
            $item = null;
        }

        try {
            $connection = $this->doctrine->getConnection();
            assert($connection instanceof Connection);
            $rows = [];

            if ($connection->createSchemaManager()->tableExists(self::TABLE)) {
                /** @var list<array{name: string, value: string, encrypted: mixed}> $found */
                $found = $connection->fetchAllAssociative('SELECT name, value, encrypted FROM '.self::TABLE);

                foreach ($found as $row) {
                    $rows[$row['name']] = [
                        $row['value'],
                        (bool) $connection->convertToPHPValue($row['encrypted'], Types::BOOLEAN),
                    ];
                }
            }
        } catch (Throwable) {
            return [];
        }

        if ($item !== null) {
            $this->cache->save($item->set($rows));
        }

        return $rows;
    }
}
