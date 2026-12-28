<?php

declare(strict_types = 1);

namespace App\Infrastructure\File;

use SensitiveParameter;

/**
 * Grava um arquivo e espera o disco confirmar.
 *
 * O Linux responde que gravou com o conteúdo ainda na memória, e só o leva
 * para o disco uns segundos depois. Se a máquina desliga antes disso, o arquivo
 * volta vazio. Quem grava num temporário e troca com rename() precisa desta
 * espera antes da troca.
 *
 * NOTA (dez/2026): criado depois de um envio de personagens que voltou inteiro
 * em branco.
 */
final class FlushedFile
{
    /**
     * @param string $path
     * @param string $content
     *
     * @return bool false = não está no disco (sem espaço, sem permissão...)
     */
    public static function write(string $path, #[SensitiveParameter] string $content): bool
    {
        $file = @fopen($path, 'wb');

        if ($file === false) {
            return false;
        }

        $written = @fwrite($file, $content) === strlen($content) && fsync($file);

        return fclose($file) && $written;
    }
}
