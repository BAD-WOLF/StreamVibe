<?php

declare(strict_types = 1);

namespace App\Domain\Setting\Repository;

use App\Domain\Setting\Entity\SettingOverride;

/**
 * Os overrides das configurações (tabela setting_override).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
interface SettingOverrideRepositoryInterface
{
    /**
     * Todos, por nome.
     *
     * @return array<string, \App\Domain\Setting\Entity\SettingOverride>
     */
    public function all(): array;

    /**
     * @param string $name
     *
     * @return \App\Domain\Setting\Entity\SettingOverride|null
     */
    public function findByName(string $name): ?SettingOverride;

    /**
     * @param \App\Domain\Setting\Entity\SettingOverride $override
     * @param bool                                        $flush
     *
     * @return void
     */
    public function save(SettingOverride $override, bool $flush = true): void;

    /**
     * @param \App\Domain\Setting\Entity\SettingOverride $override
     * @param bool                                        $flush
     *
     * @return void
     */
    public function remove(SettingOverride $override, bool $flush = true): void;
}
