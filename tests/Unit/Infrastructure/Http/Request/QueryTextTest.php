<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Http\Request;

use App\Infrastructure\Http\Request\QueryText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;

/**
 * QueryText: o texto opcional da URL.
 */
final class QueryTextTest extends TestCase
{
    /**
     * @param string      $url
     * @param string|null $expected
     */
    #[DataProvider('texts')]
    public function testReadsAnOptionalText(string $url, ?string $expected): void
    {
        self::assertSame($expected, QueryText::optional(Request::create($url), 'language'));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function texts(): iterable
    {
        yield 'a text' => ['/movies?language=pt-BR', 'pt-BR'];
        yield 'missing' => ['/movies?page=1', null];
        yield 'empty' => ['/movies?language=', null];
        yield 'zero is a text' => ['/movies?language=0', '0'];
    }

    public function testRejectsAList(): void
    {
        $this->expectException(BadRequestException::class);

        QueryText::optional(Request::create('/movies?language[]=pt-BR'), 'language');
    }
}
