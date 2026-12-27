<?php

declare(strict_types = 1);

namespace App\Domain\KeyPair\ValueObject;

/**
 * Por que o par de chaves do JWT ou do cofre não serve (null no resumo = está bom).
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
enum KeyPairProblem: string {
    /** falta a chave privada, a pública ou as duas */
    case Missing = 'missing';

    /** a privada não abre com a JWT_PASSPHRASE do ambiente */
    case Locked = 'locked';

    /** a pública não é uma chave que se consiga ler */
    case Invalid = 'invalid';

    /** a pública não é o par da privada: todo token emitido seria recusado */
    case Mismatch = 'mismatch';

    /** só no cofre: há um segredo que não abre com este par */
    case Unreadable = 'unreadable';
}
