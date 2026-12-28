<?php

declare(strict_types = 1);

namespace App\Application\Character\DTO\Upload\Request;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada do UploadCharactersUseCase (POST /owner/characters, multipart, campo "file").
 *
 * - actorId: o owner (usuário do JWT) — nunca do corpo;
 * - file: o caminho temporário do zip recebido. O nome que ele tinha no
 *   computador de quem enviou não importa e nem chega aqui.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final class UploadCharactersRequest
{
    /**
     * @param int $actorId
     * @param string|null $file
     */
    public function __construct(
        #[Assert\Positive(message: 'Actor ID must be a positive integer')]
        public private(set) int $actorId {
            /**
             * @return int
             */ get => $this->actorId;
        },
        #[Assert\NotBlank(message: 'Send a .zip file in the "file" field')]
        public private(set) ?string $file {
            /**
             * @return string|null
             */ get => $this->file;
        },
    ) {
    }
}
