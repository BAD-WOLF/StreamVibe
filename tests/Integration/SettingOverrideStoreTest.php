<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Setting\Port\SettingCipherInterface;
use App\Application\Setting\Port\SettingOverrideCacheInterface;
use App\Domain\Setting\Entity\SettingOverride;
use App\Domain\Setting\Repository\SettingOverrideRepositoryInterface;
use App\Infrastructure\Setting\SettingOverrideStore;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * SettingOverrideStore e o prefixo %env(setting:...)% no container de
 * verdade: os overrides decifrados, o cache limpo depois de uma gravação,
 * o que fica de fora (não abre, não é sobrescrevível) e a configuração do
 * Symfony lendo o override (CORS do nelmio e o FRONTEND_UI_DOMAIN do
 * Twig) num kernel novo.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingOverrideStoreTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private SettingOverrideRepositoryInterface $repository;

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->repository = static::getContainer()->get(SettingOverrideRepositoryInterface::class);
        $this->cleanDatabase();
    }

    protected function tearDown(): void
    {
        $this->cleanDatabase();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testTheOverridesAsTheConfigurationSeesThem(): void
    {
        /** @var SettingCipherInterface $cipher */
        $cipher = static::getContainer()->get(SettingCipherInterface::class);
        $this->save('LOG_LEVEL', 'debug', false);
        $this->save('TMDB_TOKEN', $cipher->encrypt('a-token-of-the-owner'), true);
        $this->save('MAILER_DSN', 'v1:' . base64_encode(str_repeat('x', 64)), true);
        $this->save('APP_SECRET', 'not-overridable', false);
        $this->save('NOT_IN_THE_CATALOG', 'x', false);

        /** @var SettingOverrideCacheInterface $store */
        $store = static::getContainer()->get(SettingOverrideCacheInterface::class);
        $this->assertInstanceOf(SettingOverrideStore::class, $store);

        $this->assertSame('debug', $store->value('LOG_LEVEL'));
        $this->assertSame('a-token-of-the-owner', $store->value('TMDB_TOKEN'));
        $this->assertNull($store->value('MAILER_DSN'), 'an override that does not open counts as none');
        $this->assertNull($store->value('APP_SECRET'), 'only the overridable settings');
        $this->assertNull($store->value('NOT_IN_THE_CATALOG'));
        $this->assertNull($store->value('FRONT_API_URL'));
    }

    public function testClearingTheCacheReadsTheDatabaseAgain(): void
    {
        $this->save('LOG_LEVEL', 'debug', false);
        /** @var SettingOverrideCacheInterface $store */
        $store = static::getContainer()->get(SettingOverrideCacheInterface::class);
        $this->assertSame('debug', $store->value('LOG_LEVEL'));

        $override = $this->repository->findByName('LOG_LEVEL');
        $this->assertNotNull($override);
        $override->change('error', false, new DateTimeImmutable(), 1, 'owner@example.com');
        $this->repository->save($override);

        $this->assertSame('debug', $store->value('LOG_LEVEL'), 'the same request keeps what it read');

        $store->clear();

        $this->assertSame('error', $store->value('LOG_LEVEL'));
    }

    /**
     * Um kernel novo (a próxima requisição) resolve %env(setting:...)% com o
     * override; sem ele, a variável de sempre.
     */
    public function testTheConfigurationReadsTheOverride(): void
    {
        $environmentCors = static::getContainer()->getParameter('nelmio_cors.defaults')['allow_origin'];
        $environmentFront = static::getContainer()->get(Environment::class)->getGlobals()['FRONTEND_UI_DOMAIN'];

        $this->save('CORS_ALLOW_ORIGIN', '^https://panel\.example$', false);
        $this->save('FRONTEND_UI_DOMAIN', 'https://front.example', false);
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => 'test']);

        $this->assertSame(['^https://panel\.example$'], static::getContainer()->getParameter('nelmio_cors.defaults')['allow_origin']);
        $this->assertSame('https://front.example', static::getContainer()->get(Environment::class)->getGlobals()['FRONTEND_UI_DOMAIN']);

        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->cleanDatabase();
        self::ensureKernelShutdown();
        self::bootKernel(['environment' => 'test']);

        $this->assertSame($environmentCors, static::getContainer()->getParameter('nelmio_cors.defaults')['allow_origin']);
        $this->assertSame($environmentFront, static::getContainer()->get(Environment::class)->getGlobals()['FRONTEND_UI_DOMAIN']);
        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
    }

    private function save(string $name, string $value, bool $encrypted): void
    {
        $this->repository->save(new SettingOverride($name, $value, $encrypted, new DateTimeImmutable(), 1, 'owner@example.com'));
    }

    private function cleanDatabase(): void
    {
        $this->entityManager->createQuery('DELETE FROM ' . SettingOverride::class . ' override')->execute();
        $this->entityManager->clear();
    }
}
