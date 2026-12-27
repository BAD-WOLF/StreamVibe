<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\Port;

use App\Domain\User\Entity\User;
use SensitiveParameter;

/**
 * Pede de novo a senha da conta antes de uma operação perigosa.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
interface PasswordConfirmationInterface {
    /**
     * @param \App\Domain\User\Entity\User $user
     * @param string $password
     * @param string $ip
     *
     * @return void
     * @throws \App\Domain\Exception\UserValidationException senha errada (400)
     * @throws \App\Domain\Exception\BusinessLogicException  tentativas demais (429)
     */
    public function confirm(User $user, #[SensitiveParameter] string $password, string $ip): void;
}
