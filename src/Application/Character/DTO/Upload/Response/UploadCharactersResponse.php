<?php

declare(strict_types = 1);

namespace App\Application\Character\DTO\Upload\Response;

use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Resposta do UploadCharactersUseCase (POST /owner/characters).
 *
 *     {"added": 214, "repeated": 3, "damaged": 0, "ignored": 1, "total": 214}
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
final class UploadCharactersResponse
{
    /**
     * @param int $added imagens novas
     * @param int $repeated imagens que já estavam guardadas (ou vieram duas vezes no zip)
     * @param int $damaged arquivos que chegaram estragados: a soma de verificação não bate, ou a imagem não abre
     * @param int $ignored arquivos que não são imagem, ou grandes demais
     * @param int $total imagens guardadas agora
     * @param string|null $message
     */
    public function __construct(
        public private(set) int $added {
            /**
             * @return int
             */ get => $this->added;
        },
        public private(set) int $repeated {
            /**
             * @return int
             */ get => $this->repeated;
        },
        public private(set) int $damaged {
            /**
             * @return int
             */ get => $this->damaged;
        },
        public private(set) int $ignored {
            /**
             * @return int
             */ get => $this->ignored;
        },
        public private(set) int $total {
            /**
             * @return int
             */ get => $this->total;
        },
        #[Ignore]
        public private(set) ?string $message = null {
            /**
             * @return string|null
             */ get => $this->message;
        },
    ) {
    }

    /**
     * @param int $added imagens novas
     * @param int $repeated imagens que já estavam guardadas (ou vieram duas vezes no zip)
     * @param int $damaged arquivos que chegaram estragados: a soma de verificação não bate, ou a imagem não abre
     * @param int $ignored arquivos que não são imagem, ou grandes demais
     * @param int $total imagens guardadas agora
     * @param string|null $message
     *
     * @return self
     */
    public static function success(int $added, int $repeated, int $damaged, int $ignored, int $total, ?string $message = null): self
    {
        return new self(added: $added, repeated: $repeated, damaged: $damaged, ignored: $ignored, total: $total, message: $message);
    }
}
