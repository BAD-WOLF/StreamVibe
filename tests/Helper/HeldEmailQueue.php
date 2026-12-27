<?php

declare(strict_types=1);

namespace App\Tests\Helper;

use App\Application\Authentication\Port\AccountEmailQueueInterface;
use Closure;

/**
 * Fila de emails dos testes unitários: segura as tarefas até o teste mandar
 * (run()), para dar para ver que a resposta saiu antes delas.
 */
final class HeldEmailQueue implements AccountEmailQueueInterface
{
    /**
     * @var list<Closure(): void>
     */
    private array $held = [];

    public function ensureAvailable(): void
    {
    }

    public function sendAfterResponse(Closure $send): void
    {
        $this->held[] = $send;
    }

    public function count(): int
    {
        return count($this->held);
    }

    public function run(): void
    {
        foreach ($this->held as $send) {
            $send();
        }

        $this->held = [];
    }
}
