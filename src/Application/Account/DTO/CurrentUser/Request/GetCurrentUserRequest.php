<?php

declare(strict_types = 1);

namespace App\Application\Account\DTO\CurrentUser\Request;

use App\Application\Shared\Validation\RecordId;

/**
 * Entrada do GetCurrentUserUseCase (GET /me): o id do usuário do JWT.
 *
 * O id vem do controller (o usuário autenticado), nunca da URL: a rota não
 * tem parâmetro, então ninguém consegue pedir os dados de outra conta por
 * ela.
 *
 * NOTA (nov/2026): criado com o GET /me.
 */
final class GetCurrentUserRequest
{
    /**
     * @param int $userId
     */
    public function __construct(
        #[RecordId(message: 'User ID must be between {{ min }} and {{ max }}')]
        public private(set) int $userId {
            /**
             * @return int
             */ get => $this->userId;
        },
    ) {
    }
}
