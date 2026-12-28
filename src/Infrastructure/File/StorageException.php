<?php

declare(strict_types=1);

namespace App\Infrastructure\File;

use RuntimeException;

/**
 * O disco não deixou gravar ou apagar um arquivo da API: sem espaço, sem
 * permissão... Quem pediu recebe um 500, e o motivo fica no log.
 *
 * NOTA (dez/2026): criada no lugar do RuntimeException, que é o mesmo de
 * qualquer outra falha.
 */
final class StorageException extends RuntimeException
{
}
