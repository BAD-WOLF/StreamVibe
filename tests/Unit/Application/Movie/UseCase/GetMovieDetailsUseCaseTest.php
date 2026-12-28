<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Movie\UseCase;

use App\Application\Movie\DTO\Details\Request\GetMovieDetailsRequest;
use App\Application\Movie\DTO\Details\Response\GetMovieDetailsResponse;
use App\Application\Movie\UseCase\Details\GetMovieDetailsUseCase;
use App\Application\Shared\DateYearExtractor;
use App\Application\Shared\Gateway\MovieDatabaseGatewayInterface;
use App\Application\Shared\RatingPercentageCalculator;
use App\Application\Shared\RequestValidator;
use App\Application\Shared\TmdbData;
use App\Application\Shared\TmdbImageUrlBuilder;
use App\Domain\Exception\BusinessLogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * GetMovieDetailsUseCase: os campos do TMDB, os objetos de dentro dele e os
 * derivados. Sem rede: o TMDB é um dublê.
 *
 * NOTA (dez/2026): criado quando o TMDB passou a chegar como TmdbData.
 */
final class GetMovieDetailsUseCaseTest extends TestCase
{
    public function testTheFieldsOfTheMovieAndTheDerivedOnes(): void
    {
        $movie = $this->execute([
            'id' => 550,
            'title' => 'Clube da Luta',
            'original_title' => 'Fight Club',
            'overview' => 'Um funcionário insone...',
            'release_date' => '1999-10-15',
            'runtime' => 139,
            'budget' => 63000000,
            'vote_average' => 8.4,
            'poster_path' => '/poster.jpg',
            'backdrop_path' => '/backdrop.jpg',
            'homepage' => null,
            'origin_country' => ['US'],
            'genres' => [['id' => 18, 'name' => 'Drama']],
            'belongs_to_collection' => ['id' => 9, 'name' => 'Coleção', 'poster_path' => null],
            'production_companies' => [['id' => 25, 'name' => 'Estúdio', 'logo_path' => '/logo.png', 'origin_country' => 'US']],
            'production_countries' => [['iso_3166_1' => 'US', 'name' => 'United States of America']],
            'spoken_languages' => [['english_name' => 'English', 'iso_639_1' => 'en', 'name' => 'English']],
            'a_new_field_of_tmdb' => 'not shown',
        ]);

        self::assertSame([550, 'Clube da Luta', 'Fight Club', 139, 63000000, null], [
            $movie->id, $movie->title, $movie->original_title, $movie->runtime, $movie->budget, $movie->homepage,
        ]);
        self::assertSame(['US'], $movie->origin_country);
        self::assertSame('Drama', $movie->genres[0]->name ?? null);
        self::assertSame('Coleção', $movie->belongs_to_collection?->name);
        self::assertSame('/logo.png', $movie->production_companies[0]->logo_path ?? null);
        self::assertSame('US', $movie->production_countries[0]->iso_3166_1 ?? null);
        self::assertSame('en', $movie->spoken_languages[0]->iso_639_1 ?? null);

        self::assertSame('https://image.tmdb.org/t/p/w500/poster.jpg', $movie->poster_url);
        self::assertSame('https://image.tmdb.org/t/p/w1280/backdrop.jpg', $movie->backdrop_url);
        self::assertSame('https://image.tmdb.org/t/p/w342/poster.jpg', $movie->thumbnail_url);
        self::assertSame([1999, 84, '2h 19m'], [$movie->release_year, $movie->rating_percentage, $movie->formatted_runtime]);
        self::assertSame('Movie details retrieved successfully', $movie->message);
    }

    public function testAMovieWithAlmostNothing(): void
    {
        $movie = $this->execute(['id' => 1, 'release_date' => '', 'runtime' => 0]);

        self::assertSame(['', '', null, 0, null], [
            $movie->title, $movie->release_date, $movie->release_year, $movie->rating_percentage, $movie->formatted_runtime,
        ]);
        self::assertSame([null, null, null, null], [$movie->poster_url, $movie->backdrop_url, $movie->thumbnail_url, $movie->belongs_to_collection]);
        self::assertSame([[], [], []], [$movie->genres, $movie->production_companies, $movie->spoken_languages]);
    }

    public function testAnAnswerWithoutTheIdIsAMissingMovie(): void
    {
        $this->expectException(BusinessLogicException::class);
        $this->expectExceptionCode(404);

        $this->execute(['status_message' => '?']);
    }

    /**
     * @param array<string, mixed> $answer o JSON do TMDB
     */
    private function execute(array $answer): GetMovieDetailsResponse
    {
        $gateway = $this->createStub(MovieDatabaseGatewayInterface::class);
        $gateway->method('getMovieDetails')->willReturn(new TmdbData($answer));

        return new GetMovieDetailsUseCase(
            $gateway,
            new RequestValidator(Validation::createValidator(), new NullLogger()),
            new TmdbImageUrlBuilder(),
            new DateYearExtractor(),
            new RatingPercentageCalculator(),
            new NullLogger(),
            new IdentityTranslator(),
        )->execute(new GetMovieDetailsRequest(movieId: 550));
    }
}
