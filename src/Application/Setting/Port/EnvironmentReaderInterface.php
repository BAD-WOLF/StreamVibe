<?php

declare(strict_types = 1);

namespace App\Application\Setting\Port;

/**
 * Porta para ler de onde vem uma variável de ambiente: cada fonte que a
 * define, na ordem em que o Symfony as consulta, e qual delas vale.
 *
 * A ordem (Symfony): uma variável de verdade do servidor ganha dos
 * arquivos .env; entre os arquivos, .env.<ambiente>.local > .env.<ambiente>
 * > .env.local (fora do test) > .env — ou só o .env.local.php, quando o
 * composer dump-env o gerou. Vazia ou ausente, vale o cofre; e, por fim, o
 * padrão da configuração.
 *
 * A implementação (Infrastructure\Setting\DotenvEnvironmentReader) lê os
 * arquivos e o cofre de novo, sem mexer no ambiente do processo.
 *
 * NOTA (dez/2026): criada com as configurações do owner.
 */
interface EnvironmentReaderInterface
{
    /**
     * As fontes que definem a variável, da que vale mais para a que vale
     * menos (vazio = nenhuma).
     *
     * @param string $name
     *
     * @return list<\App\Application\Setting\Shared\EnvironmentLayer>
     */
    public function layers(string $name): array;

    /**
     * Os nomes de todas as variáveis que os arquivos .env (ou o .env.local.php)
     * e o cofre definem — as do servidor ficam de fora (PATH, HOSTNAME...).
     *
     * @return list<string>
     */
    public function names(): array;
}
