<?php

declare(strict_types = 1);

namespace App\Application\Setting\Port;

/**
 * Porta para a criptografia dos overrides de segredos: cifrar o valor que
 * vai para o banco, decifrar o que vem dele e tirar a impressão digital que
 * o painel mostra no lugar do segredo.
 *
 * A implementação (Infrastructure\Setting\SodiumSettingCipher) deriva as
 * chaves do APP_SECRET.
 *
 * NOTA (dez/2026): criada com as configurações do owner.
 */
interface SettingCipherInterface
{
    /**
     * @param string $value
     *
     * @return string o valor cifrado, em texto (para a coluna do banco)
     */
    public function encrypt(#[\SensitiveParameter] string $value): string;

    /**
     * @param string $encrypted
     *
     * @return string|null null = não abre (o APP_SECRET mudou, ou o valor foi corrompido)
     */
    public function decrypt(string $encrypted): ?string;

    /**
     * Uma impressão digital curta do valor: a mesma para o mesmo valor
     * nesta instalação, sem revelar o valor. Serve para ver se duas fontes
     * têm o mesmo segredo.
     *
     * @param string $value
     *
     * @return string
     */
    public function fingerprint(#[\SensitiveParameter] string $value): string;
}
