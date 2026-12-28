<?php

declare(strict_types = 1);

namespace App\Application\Character\Port;

use App\Application\Character\Shared\UnpackedCharacters;

/**
 * As imagens das personagens que enfeitam as telas do front, guardadas na
 * máquina que roda a API.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
interface CharacterStoreInterface
{
    /**
     * Este servidor consegue abrir um zip e gravar as imagens?
     *
     * @return bool
     */
    public function writable(): bool;

    /**
     * O nome de cada imagem guardada.
     *
     * @return list<string>
     */
    public function names(): array;

    /**
     * O caminho de uma imagem guardada; null = não existe.
     *
     * @param string $name
     *
     * @return string|null
     */
    public function path(string $name): ?string;

    /**
     * Tira do zip todas as imagens, em qualquer pasta dele, e as soma às que
     * já estão guardadas.
     *
     * @param string $zip caminho do arquivo
     *
     * @return \App\Application\Character\Shared\UnpackedCharacters
     *
     * @throws \App\Domain\Exception\UserValidationException não é um zip, ou não tem nenhuma imagem
     */
    public function unpack(string $zip): UnpackedCharacters;

    /**
     * Apaga todas as imagens guardadas.
     *
     * @return int quantas eram
     */
    public function clear(): int;
}
