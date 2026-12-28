<?php

declare(strict_types = 1);

namespace App\Application\Shared\Port;

use App\Domain\User\Entity\User;
use SensitiveParameter;

/**
 * Confere a senha da conta antes de uma operação que só o dono dela pode
 * fazer: trocar as chaves da API (owner) e confirmar o email do cadastro.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner. Era
 * do KeyPair; veio para cá quando a confirmação do email passou a usar.
 */
interface PasswordConfirmationInterface
{
    /**
     * @param \App\Domain\User\Entity\User $user
     * @param string $password
     * @param string $ip
     *
     * @return void
     *
     * @throws \App\Domain\Exception\UserValidationException senha errada (400)
     * @throws \App\Domain\Exception\BusinessLogicException  tentativas demais (429)
     */
    public function confirm(User $user, #[SensitiveParameter] string $password, string $ip): void;
}
