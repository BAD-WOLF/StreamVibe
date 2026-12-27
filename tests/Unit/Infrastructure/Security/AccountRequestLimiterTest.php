<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Security;

use App\Domain\Exception\RateLimitExceededException;
use App\Infrastructure\Security\AccountRequestLimiter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * AccountRequestLimiter: quantos emails uma pessoa recebe e quantos endereços
 * um IP testa, por hora.
 *
 * NOTA (dez/2026): criado na revisão de segurança da fase 6.
 */
final class AccountRequestLimiterTest extends TestCase
{
    private MockClock $clock;

    private RequestStack $requests;

    private AccountRequestLimiter $limiter;

    protected function setUp(): void
    {
        $this->clock = new MockClock();
        $this->requests = new RequestStack();
        $this->limiter = new AccountRequestLimiter(new ArrayAdapter(), $this->clock, $this->requests, new IdentityTranslator());
    }

    /**
     * Trocar de IP não ajuda: a caixa de entrada é a mesma.
     */
    public function testAnAddressStopsReceivingAfterTheMaximumFromAnyIp(): void
    {
        for ($i = 1; $i <= AccountRequestLimiter::MAX_PER_EMAIL; $i++) {
            self::assertNull($this->secondsRefused('ana@example.com', "203.0.113.{$i}"), "refused at request {$i}");
        }

        self::assertSame(AccountRequestLimiter::WINDOW_SECONDS, $this->secondsRefused(' Ana@Example.com', '203.0.113.99'));
        self::assertNull($this->secondsRefused('bia@example.com', '203.0.113.99'));
    }

    public function testAnIpStopsAfterTheMaximumOfAddresses(): void
    {
        for ($i = 1; $i <= AccountRequestLimiter::MAX_PER_IP; $i++) {
            self::assertNull($this->secondsRefused("person{$i}@example.com", '203.0.113.10'), "refused at request {$i}");
        }

        self::assertSame(AccountRequestLimiter::WINDOW_SECONDS, $this->secondsRefused('another@example.com', '203.0.113.10'));
        self::assertNull($this->secondsRefused('another@example.com', '203.0.113.11'));
    }

    public function testTheAddressesOfAnIpv6NetworkCountTogether(): void
    {
        for ($i = 1; $i <= AccountRequestLimiter::MAX_PER_IP; $i++) {
            $this->secondsRefused("person{$i}@example.com", sprintf('2001:db8:1:2::%x', $i));
        }

        self::assertNotNull($this->secondsRefused('another@example.com', '2001:db8:1:2:ffff::1'));
        self::assertNull($this->secondsRefused('another@example.com', '2001:db8:1:3::1'));
    }

    public function testTheWindowStartsAtTheFirstRequestAndEnds(): void
    {
        for ($i = 1; $i <= AccountRequestLimiter::MAX_PER_EMAIL; $i++) {
            $this->secondsRefused('ana@example.com', '203.0.113.10');
            $this->clock->sleep(60);
        }

        $left = AccountRequestLimiter::WINDOW_SECONDS - 60 * AccountRequestLimiter::MAX_PER_EMAIL;
        self::assertSame($left, $this->secondsRefused('ana@example.com', '203.0.113.10'));

        $this->clock->sleep($left);

        self::assertNull($this->secondsRefused('ana@example.com', '203.0.113.10'));
    }

    /**
     * Um pedido recusado por causa do email não gasta a cota do IP.
     */
    public function testARefusedRequestDoesNotCount(): void
    {
        for ($i = 0; $i < AccountRequestLimiter::MAX_PER_IP * 2; $i++) {
            $this->secondsRefused('ana@example.com', '203.0.113.10');
        }

        self::assertNull($this->secondsRefused('bia@example.com', '203.0.113.10'));
    }

    /**
     * @return int|null null quando o pedido passou
     */
    private function secondsRefused(string $email, string $ip): ?int
    {
        $this->requests->push(new Request(server: ['REMOTE_ADDR' => $ip]));

        try {
            $this->limiter->attempt($email);

            return null;
        } catch (RateLimitExceededException $exception) {
            return $exception->getContext()['retry_after'];
        } finally {
            $this->requests->pop();
        }
    }
}
