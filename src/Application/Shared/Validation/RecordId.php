<?php

declare(strict_types = 1);

namespace App\Application\Shared\Validation;

use Attribute;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * O número (id) de uma conta ou de uma sessão, que vem do endereço: de 1 ao
 * maior número que cabe na coluna do banco. Null passa.
 *
 *     #[RecordId(message: 'User ID must be between {{ min }} and {{ max }}')]
 *
 * NOTA (dez/2026): criado na revisão de segurança. Um número maior que MAX ia
 * até o banco, que o recusava: 500, no lugar de um 400.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
final class RecordId extends Compound
{
    /**
     * O maior INTEGER do PostgreSQL.
     */
    public const int MAX = 2_147_483_647;

    /**
     * @param string            $message
     * @param list<string>|null $groups
     * @param mixed             $payload
     */
    public function __construct(
        private readonly string $message,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(groups: $groups, payload: $payload);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return \Symfony\Component\Validator\Constraint[]
     */
    #[\Override]
    protected function getConstraints(array $options): array
    {
        return [new Assert\Range(notInRangeMessage: $this->message, min: 1, max: self::MAX)];
    }
}
