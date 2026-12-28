<?php

declare(strict_types = 1);

namespace App\Application\Character\Shared;

/**
 * O que saiu de um zip de personagens.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final readonly class UnpackedCharacters
{
    /**
     * @param int $added imagens novas
     * @param int $repeated imagens que já estavam guardadas (ou vieram duas vezes no zip)
     * @param int $damaged arquivos que chegaram estragados: a soma de verificação não bate, ou a imagem não abre
     * @param int $ignored arquivos que não são imagem, ou grandes demais
     */
    public function __construct(
        public int $added,
        public int $repeated,
        public int $damaged,
        public int $ignored,
    ) {
    }
}
