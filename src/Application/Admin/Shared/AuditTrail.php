<?php

declare(strict_types = 1);

namespace App\Application\Admin\Shared;

use App\Domain\Audit\Entity\AuditLogEntry;
use App\Domain\Audit\Repository\AuditLogRepositoryInterface;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\User\Entity\User;
use DateTimeImmutable;

/**
 * Registra no log de auditoria uma ação sobre uma conta (record()) ou sobre
 * uma configuração (recordSetting()).
 *
 * $flush = false quando a ação também grava a conta (verificar, bloquear,
 * mudar papel, excluir): a entrada vai para o banco junto com a conta, na
 * mesma transação — a ação e o registro dela acontecem juntos ou não
 * acontecem. true quando a conta não muda (reenvio do email, sessões).
 *
 * `details` sempre leva `role`: o papel da conta depois da ação.
 *
 * NOTA (nov/2026): criado com a administração de contas.
 *
 * NOTA (dez/2026): recordSetting(), com as configurações do owner — sem
 * conta afetada; `details` leva `setting` (o nome da variável).
 */
final readonly class AuditTrail
{
    /**
     * @param \App\Domain\Audit\Repository\AuditLogRepositoryInterface $auditLogRepository
     */
    public function __construct(
        private AuditLogRepositoryInterface $auditLogRepository,
    ) {
    }

    /**
     * @param \App\Domain\Audit\ValueObject\AuditAction $action
     * @param \App\Domain\User\Entity\User|null         $actor   null = o console
     * @param \App\Domain\User\Entity\User              $target
     * @param array<string, scalar|null>                $details além do `role`
     * @param bool                                      $flush
     *
     * @return void
     */
    public function record(
        AuditAction $action,
        ?User $actor,
        User $target,
        array $details,
        bool $flush,
    ): void {
        $this->auditLogRepository->save(
            new AuditLogEntry(
                action: $action,
                occurredAt: new DateTimeImmutable(),
                actorId: $actor?->getId(),
                actorEmail: $actor?->getEmail(),
                targetUserId: $target->getId(),
                targetEmail: $target->getEmail(),
                details: ['role' => $target->getRole()->value] + $details,
            ),
            $flush,
        );
    }

    /**
     * Uma ação sobre uma configuração (SettingChanged, SettingReset).
     *
     * @param \App\Domain\Audit\ValueObject\AuditAction $action
     * @param \App\Domain\User\Entity\User|null         $actor   null = o console
     * @param string                                    $setting o nome da variável
     * @param array<string, scalar|null>                $details além do `setting` (nunca o valor de um segredo)
     * @param bool                                      $flush
     *
     * @return void
     */
    public function recordSetting(
        AuditAction $action,
        ?User $actor,
        string $setting,
        array $details,
        bool $flush,
    ): void {
        $this->auditLogRepository->save(
            new AuditLogEntry(
                action: $action,
                occurredAt: new DateTimeImmutable(),
                actorId: $actor?->getId(),
                actorEmail: $actor?->getEmail(),
                targetUserId: null,
                targetEmail: null,
                details: ['setting' => $setting] + $details,
            ),
            $flush,
        );
    }

    /**
     * NOTA (dez/2026): a troca do par de chaves do JWT ou do cofre. Sem conta afetada.
     *
     * @param \App\Domain\Audit\ValueObject\AuditAction $action
     * @param \App\Domain\User\Entity\User              $actor
     * @param array<string, scalar|null>                 $details impressões digitais; nunca as chaves
     *
     * @return void
     */
    public function recordKeyPair(AuditAction $action, User $actor, array $details): void
    {
        $this->auditLogRepository->save(
            new AuditLogEntry(
                action: $action,
                occurredAt: new DateTimeImmutable(),
                actorId: $actor->getId(),
                actorEmail: $actor->getEmail(),
                targetUserId: null,
                targetEmail: null,
                details: $details,
            ),
        );
    }

    /**
     * NOTA (dez/2026): as personagens do front (enviar um zip, apagar todas).
     * Sem conta afetada.
     *
     * @param \App\Domain\Audit\ValueObject\AuditAction $action
     * @param \App\Domain\User\Entity\User              $actor
     * @param array<string, int>                         $details as contagens
     *
     * @return void
     */
    public function recordCharacters(AuditAction $action, User $actor, array $details): void
    {
        $this->auditLogRepository->save(
            new AuditLogEntry(
                action: $action,
                occurredAt: new DateTimeImmutable(),
                actorId: $actor->getId(),
                actorEmail: $actor->getEmail(),
                targetUserId: null,
                targetEmail: null,
                details: $details,
            ),
        );
    }
}
