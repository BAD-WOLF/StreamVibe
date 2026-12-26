<?php

declare(strict_types = 1);

namespace App\Application\Setting\Port;

/**
 * Porta para os overrides como a configuração em execução os vê: lidos do
 * banco, decifrados e guardados em cache (a configuração os consulta a cada
 * requisição).
 *
 * Quem grava ou remove um override limpa o cache (clear()), para a mudança
 * valer já na próxima requisição.
 *
 * A implementação (Infrastructure\Setting\SettingOverrideStore) nunca
 * derruba a requisição: com o banco fora do ar (ou antes da migration),
 * fica sem overrides e vale o ambiente.
 *
 * NOTA (dez/2026): criada com as configurações do owner.
 */
interface SettingOverrideCacheInterface {
    /**
     * O override da variável, decifrado; null = nenhum (ou não abre).
     *
     * @param string $name
     *
     * @return string|null
     */
    public function value(string $name): ?string;

    /**
     * @return void
     */
    public function clear(): void;
}
