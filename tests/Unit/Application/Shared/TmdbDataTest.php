<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Shared;

use App\Application\Shared\TmdbData;
use PHPUnit\Framework\TestCase;

/**
 * TmdbData: cada campo do JSON do TMDB com o seu tipo, mesmo quando falta ou
 * vem com outra forma.
 *
 * NOTA (dez/2026): criado com a classe.
 */
final class TmdbDataTest extends TestCase
{
    public function testEachFieldComesWithItsType(): void
    {
        $data = new TmdbData([
            'id' => '550',
            'title' => 'Clube da Luta',
            'vote_average' => 8,
            'adult' => false,
            'video' => true,
            'runtime' => 139,
            'homepage' => '',
            'genre_ids' => [18, '53'],
            'origin_country' => ['US'],
        ]);

        self::assertSame(550, $data->int('id'));
        self::assertSame('Clube da Luta', $data->string('title'));
        self::assertSame(8.0, $data->float('vote_average'));
        self::assertSame([false, true], [$data->bool('adult'), $data->bool('video')]);
        self::assertSame(139, $data->nullableInt('runtime'));
        self::assertSame('', $data->nullableString('homepage'));
        self::assertSame([null, 'Clube da Luta'], [$data->filledString('homepage'), $data->filledString('title')]);
        self::assertSame([18, 53], $data->ints('genre_ids'));
        self::assertSame(['US'], $data->strings('origin_country'));
        self::assertTrue($data->has('id'));
        self::assertSame('id', $data->names()[0]);
    }

    public function testAMissingFieldIsTheEmptyValueOfItsType(): void
    {
        $this->assertEmptyValues(new TmdbData([]));
        $this->assertEmptyValues(new TmdbData(['field' => null]));
    }

    /**
     * Uma lista onde devia haver um texto ou um número.
     */
    public function testAFieldWithAnotherShapeIsAlsoEmpty(): void
    {
        $data = new TmdbData(['field' => ['unexpected']]);

        self::assertSame([0, 0.0, ''], [$data->int('field'), $data->float('field'), $data->string('field')]);
        self::assertSame([null, null, null], [$data->nullableInt('field'), $data->nullableString('field'), $data->filledString('field')]);
        self::assertSame([], $data->objects('field'));
        self::assertSame([], new TmdbData(['field' => 'text'])->strings('field'));
        self::assertNull(new TmdbData(['field' => 'text'])->object('field'));
    }

    public function testObjectsInsideTheObject(): void
    {
        $data = new TmdbData([
            'belongs_to_collection' => ['id' => 9],
            'cast' => [['name' => 'Ana'], 'not an object', ['name' => 'Bia']],
            'crew' => [],
        ]);

        self::assertSame(9, $data->object('belongs_to_collection')?->int('id'));
        self::assertSame(['Ana', 'Bia'], array_map(static fn(TmdbData $member): string => $member->string('name'), $data->objects('cast')));
        self::assertSame([true, true, false], [$data->hasList('cast'), $data->hasList('crew'), $data->hasList('guests')]);
    }

    private function assertEmptyValues(TmdbData $data): void
    {
        self::assertSame([0, 0.0, '', false], [$data->int('field'), $data->float('field'), $data->string('field'), $data->bool('field')]);
        self::assertSame([null, null, null], [$data->nullableInt('field'), $data->nullableString('field'), $data->filledString('field')]);
        self::assertSame([[], [], []], [$data->ints('field'), $data->strings('field'), $data->objects('field')]);
        self::assertNull($data->object('field'));
        self::assertFalse($data->has('field'));
    }
}
