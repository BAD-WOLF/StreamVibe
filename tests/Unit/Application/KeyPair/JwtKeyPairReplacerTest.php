<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\KeyPair;

use App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary;
use App\Application\KeyPair\Port\JwtKeyPairStoreInterface;
use App\Application\KeyPair\Port\PasswordConfirmationInterface;
use App\Application\KeyPair\Shared\JwtKeyPair;
use App\Application\KeyPair\Shared\JwtKeyPairReplacer;
use App\Domain\Audit\ValueObject\AuditAction;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\User\ValueObject\Role;
use App\Tests\Unit\Application\Admin\AdminTestCase;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * A ordem da troca do par de chaves: disco, senha, par novo, troca e log.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final class JwtKeyPairReplacerTest extends AdminTestCase
{
    public function testTheChangeIsRecordedWithTheFingerprints(): void
    {
        $this->replace(writable: true, fingerprint: 'new');

        self::assertSame(['password', 'create', 'replace', 'audit:jwt_keys_generated:flush'], $this->events);
        self::assertSame(['environment' => 'prod', 'fingerprint' => 'new', 'previous_fingerprint' => 'old'], $this->onlyEntry()->details);
    }

    public function testAReadOnlyServerAnswers409BeforeAskingForAnything(): void
    {
        $this->assertConflict(fn() => $this->replace(writable: false, fingerprint: 'new'));
        self::assertSame([], $this->events);
    }

    public function testTheSamePairAnswers409(): void
    {
        $this->assertConflict(fn() => $this->replace(writable: true, fingerprint: 'old'));
        self::assertSame(['password', 'create'], $this->events);
    }

    private function assertConflict(callable $change): void
    {
        try {
            $change();
            self::fail('Expected a conflict');
        } catch (BusinessLogicException $exception) {
            self::assertSame(409, $exception->getCode());
        }
    }

    private function replace(bool $writable, string $fingerprint): void
    {
        $store = $this->createStub(JwtKeyPairStoreInterface::class);
        $store->method('summary')->willReturn(new JwtKeyPairSummary('prod', 'old', 4096, null, null, $writable));
        $store->method('replace')->willReturnCallback(function (JwtKeyPair $keyPair, callable $onReplaced): void {
            $this->events[] = 'replace';
            $onReplaced();
        });
        $password = $this->createStub(PasswordConfirmationInterface::class);
        $password->method('confirm')->willReturnCallback(function (): void {
            $this->events[] = 'password';
        });

        new JwtKeyPairReplacer($store, $password, $this->users($this->user(1, Role::Owner)), $this->auditTrail(), new IdentityTranslator())
            ->replace(AuditAction::JwtKeysGenerated, 1, 'password', '127.0.0.1', function () use ($fingerprint): JwtKeyPair {
                $this->events[] = 'create';

                return new JwtKeyPair('private', 'public', $fingerprint);
            });
    }
}
