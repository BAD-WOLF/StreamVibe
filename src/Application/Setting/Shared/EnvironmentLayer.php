<?php

declare(strict_types = 1);

namespace App\Application\Setting\Shared;

/**
 * Uma fonte do ambiente para uma variável (EnvironmentReaderInterface): de
 * onde vem, o valor que ela dá e se é a que o ambiente usa.
 *
 * - origin: "server" (uma variável de verdade do servidor ou do contêiner),
 *   o arquivo (".env.prod.local", ".env.dev", ".env.local", ".env", ou
 *   ".env.local.php", o compilado do composer dump-env), "vault" (o cofre
 *   de segredos do Symfony) ou "default" (o valor que a configuração usa
 *   quando a variável não existe ou está vazia — o do LOG_LEVEL);
 * - value: o valor cru, com segredo e tudo; null = a fonte tem a variável,
 *   mas não deu para ler (o cofre sem a chave de decifrar). Nunca sai pela
 *   API assim: o SettingResolver esconde os segredos;
 * - active: a que vale no ambiente (sem contar o override do banco). Só
 *   uma, ou nenhuma quando a variável não está definida.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class EnvironmentLayer
{
    /**
     * @param string      $origin
     * @param string|null $value
     * @param bool        $active
     */
    public function __construct(
        public string $origin,
        public ?string $value,
        public bool $active,
    ) {
    }
}
