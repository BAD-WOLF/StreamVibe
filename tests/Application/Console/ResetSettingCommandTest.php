<?php

declare(strict_types=1);

namespace App\Tests\Application\Console;

use App\Domain\Audit\Entity\AuditLogEntry;
use App\Domain\Setting\Entity\SettingOverride;
use App\Tests\Helper\DatabaseTestTrait;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:setting:reset: a saída pelo console quando um override tranca o
 * painel — remove o override (o nome em qualquer caixa) e registra no log
 * sem actor.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class ResetSettingCommandTest extends KernelTestCase
{
    use DatabaseTestTrait;

    private CommandTester $command;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->setupTestDatabase();

        $this->command = new CommandTester(new Application($kernel)->find('app:setting:reset'));
    }

    protected function tearDown(): void
    {
        $this->teardownTestDatabase();
        parent::tearDown();
    }

    public function testRemovesTheOverride(): void
    {
        $this->entityManager->persist(new SettingOverride('CORS_ALLOW_ORIGIN', '^https://wrong\.example$', false, new DateTimeImmutable(), 1, 'owner@example.com'));
        $this->entityManager->flush();

        $status = $this->command->execute(['name' => 'cors_allow_origin']);

        $this->assertSame(Command::SUCCESS, $status);
        $this->assertStringContainsString('CORS_ALLOW_ORIGIN: the override was removed', $this->display());

        $this->entityManager->clear();
        $this->assertNull($this->entityManager->find(SettingOverride::class, 'CORS_ALLOW_ORIGIN'));

        $entries = $this->entityManager->getRepository(AuditLogEntry::class)->findAll();
        $this->assertCount(1, $entries);
        $this->assertSame(['setting_reset', null], [$entries[0]->action->value, $entries[0]->actorId]);
        $this->assertSame(['setting' => 'CORS_ALLOW_ORIGIN', 'previous_value' => '^https://wrong\.example$'], $entries[0]->details);
    }

    public function testWhatCannotBeRemoved(): void
    {
        $this->assertSame(Command::FAILURE, $this->command->execute(['name' => 'LOG_LEVEL']));
        $this->assertStringContainsString('This setting has no override', $this->display());

        $this->assertSame(Command::FAILURE, $this->command->execute(['name' => 'APP_SECRET']));
        $this->assertStringContainsString('can only be changed on the server', $this->display());

        $this->assertSame(Command::FAILURE, $this->command->execute(['name' => 'NOPE']));
        $this->assertStringContainsString('not found', $this->display());

        $this->assertSame(Command::FAILURE, $this->command->execute(['name' => 'not a name']));
        $this->assertStringContainsString('Name must be the name of an environment variable', $this->display());
    }

    /**
     * A saída do comando numa linha só (o SymfonyStyle quebra as mensagens
     * longas na largura do terminal).
     */
    private function display(): string
    {
        return (string) preg_replace('/\s+/', ' ', $this->command->getDisplay());
    }
}
