<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Person\UseCase;

use App\Application\Person\DTO\Details\Request\GetPersonDetailsRequest;
use App\Application\Person\DTO\Details\Response\GetPersonDetailsResponse;
use App\Application\Person\UseCase\Details\GetPersonDetailsUseCase;
use App\Application\Shared\DateYearExtractor;
use App\Application\Shared\Gateway\MovieDatabaseGatewayInterface;
use App\Application\Shared\RequestValidator;
use App\Application\Shared\TmdbData;
use App\Application\Shared\TmdbImageUrlBuilder;
use App\Domain\Exception\BusinessLogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Validator\Validation;

/**
 * GetPersonDetailsUseCase: os campos do TMDB e os derivados (idade, datas por
 * extenso, fotos). Sem rede: o TMDB é um dublê.
 *
 * NOTA (dez/2026): criado quando o TMDB passou a chegar como TmdbData.
 */
final class GetPersonDetailsUseCaseTest extends TestCase
{
    public function testAPersonWhoDied(): void
    {
        $person = $this->execute([
            'id' => 7,
            'name' => 'Ana Prado',
            'biography' => "Primeira linha.\r\n\r\n\r\n\r\nSegunda.  ",
            'birthday' => '1950-03-10',
            'deathday' => '2000-03-09',
            'gender' => 1,
            'profile_path' => '/ana.jpg',
            'also_known_as' => ['A. Prado'],
            'popularity' => 5.1,
        ]);

        self::assertSame([7, 'Ana Prado', ['A. Prado'], 5.1], [$person->id, $person->name, $person->also_known_as, $person->popularity]);
        self::assertSame([49, false, 'Female'], [$person->age, $person->is_alive, $person->gender_display]);
        self::assertSame([1950, 2000], [$person->birth_year, $person->death_year]);
        self::assertSame(['March 10, 1950', 'March 9, 2000'], [$person->formatted_birth_date, $person->formatted_death_date]);
        self::assertSame("Primeira linha.\n\nSegunda.", $person->formatted_biography);
        self::assertSame('https://image.tmdb.org/t/p/w185/ana.jpg', $person->profile_url);
        self::assertSame('https://image.tmdb.org/t/p/original/ana.jpg', $person->profile_original_url);
    }

    public function testAPersonWithAlmostNothing(): void
    {
        $person = $this->execute(['id' => 7, 'birthday' => '', 'deathday' => '']);

        self::assertSame([null, true, 'Not specified', null], [$person->age, $person->is_alive, $person->gender_display, $person->profile_url]);
        self::assertSame([null, null, null], [$person->birth_year, $person->formatted_birth_date, $person->formatted_biography]);
    }

    public function testAnAnswerWithoutTheIdIsAMissingPerson(): void
    {
        $this->expectException(BusinessLogicException::class);
        $this->expectExceptionCode(404);

        $this->execute([]);
    }

    /**
     * @param array<string, mixed> $answer o JSON do TMDB
     */
    private function execute(array $answer): GetPersonDetailsResponse
    {
        $gateway = $this->createStub(MovieDatabaseGatewayInterface::class);
        $gateway->method('getPersonDetails')->willReturn(new TmdbData($answer));

        return new GetPersonDetailsUseCase(
            movieDatabaseGateway: $gateway,
            requestValidator: new RequestValidator(Validation::createValidator(), new NullLogger()),
            imageUrlBuilder: new TmdbImageUrlBuilder(),
            yearExtractor: new DateYearExtractor(),
            logger: new NullLogger(),
            translator: new IdentityTranslator(),
        )->execute(new GetPersonDetailsRequest(personId: 7));
    }
}
