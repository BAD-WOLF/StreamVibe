<?php

declare(strict_types = 1);

namespace App\Application\Person\UseCase\TvCredits;

use App\Application\Person\DTO\TvCredits\Request\GetPersonTvCreditsRequest;
use App\Application\Person\DTO\TvCredits\Response\GetPersonTvCreditsResponse;
use App\Application\Person\DTO\TvCredits\Response\Model\TvCastCredit;
use App\Application\Person\DTO\TvCredits\Response\Model\TvCrewCredit;
use App\Application\Shared\DateYearExtractor;
use App\Application\Shared\Gateway\MovieDatabaseGatewayInterface;
use App\Application\Shared\RatingPercentageCalculator;
use App\Application\Shared\RequestValidator;
use App\Application\Shared\TmdbData;
use App\Application\Shared\TmdbImageUrlBuilder;
use App\Domain\Exception\BusinessLogicException;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Créditos de TV de uma pessoa: as séries em que ela atuou (cast) e em que
 * trabalhou na equipe técnica (crew), via TMDB /person/{id}/tv_credits.
 *
 * NOTA (out/2026): criado agora. Antes existia só o placeholder
 * includeTvCredits no GetPersonDetailsUseCase, que sempre devolvia null.
 * Espelha o GetPersonMovieCreditsUseCase: mesma validação, mesmos erros
 * (400 validação, 404 pessoa inexistente, 502/503 TMDB), mesmos tamanhos
 * de imagem (w342/w780) e o mesmo jeito de montar os campos comuns
 * (tvFields()).
 */
final readonly class GetPersonTvCreditsUseCase
{
    /**
     * @param \App\Application\Shared\Gateway\MovieDatabaseGatewayInterface $movieDatabaseGateway
     * @param \App\Application\Shared\RequestValidator                      $requestValidator
     * @param \App\Application\Shared\TmdbImageUrlBuilder                   $imageUrlBuilder
     * @param \App\Application\Shared\DateYearExtractor                     $yearExtractor
     * @param \App\Application\Shared\RatingPercentageCalculator            $ratingCalculator
     * @param \Psr\Log\LoggerInterface                                      $logger
     * @param \Symfony\Contracts\Translation\TranslatorInterface            $translator
     */
    public function __construct(
        private MovieDatabaseGatewayInterface $movieDatabaseGateway,
        private RequestValidator $requestValidator,
        private TmdbImageUrlBuilder $imageUrlBuilder,
        private DateYearExtractor $yearExtractor,
        private RatingPercentageCalculator $ratingCalculator,
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param \App\Application\Person\DTO\TvCredits\Request\GetPersonTvCreditsRequest $request
     *
     * @return \App\Application\Person\DTO\TvCredits\Response\GetPersonTvCreditsResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\BusinessLogicException
     * @throws \App\Domain\Exception\ExternalServiceException
     */
    public function execute(
        GetPersonTvCreditsRequest $request,
    ): GetPersonTvCreditsResponse {
        $this->requestValidator->validate(
            $request,
            'person_tv_credits_request',
            ['person_id' => $request->personId],
        );

        $credits = $this->movieDatabaseGateway->getPersonTvCredits(
            $request->personId,
            $request->language,
        );

        if (!$credits->has('id')) {
            $this->logger->warning('Person not found for TV credits lookup', [
                'person_id' => $request->personId,
            ]);

            throw BusinessLogicException::notFound('Person', $request->personId);
        }

        $cast = array_map(
            fn(TmdbData $show): TvCastCredit => new TvCastCredit(
                ...$this->tvFields($show),
                character: $show->string('character'),
                credit_id: $show->string('credit_id'),
            ),
            $credits->objects('cast'),
        );

        $crew = array_map(
            fn(TmdbData $show): TvCrewCredit => new TvCrewCredit(
                ...$this->tvFields($show),
                job: $show->string('job'),
                department: $show->string('department'),
                credit_id: $show->string('credit_id'),
            ),
            $credits->objects('crew'),
        );

        $this->logger->info('Person TV credits retrieved successfully', [
            'person_id' => $request->personId,
            'cast_count' => count($cast),
            'crew_count' => count($crew),
        ]);

        return GetPersonTvCreditsResponse::success(
            personId: $credits->int('id'),
            cast: $cast,
            crew: $crew,
            message: $this->translator->trans(
                'Person TV credits retrieved successfully',
            ),
        );
    }

    /**
     * Campos de série comuns a TvCastCredit e TvCrewCredit, como
     * argumentos nomeados.
     *
     * @param \App\Application\Shared\TmdbData $show
     *
     * @return array{
     *     id: int, name: string, original_name: string, episode_count: int, first_air_date: string|null,
     *     poster_path: string|null, backdrop_path: string|null, vote_average: float, vote_count: int, popularity: float,
     *     adult: bool, genre_ids: list<int>, origin_country: list<string>, original_language: string, overview: string,
     *     poster_url: string|null, backdrop_url: string|null, first_air_year: int|null, rating_percentage: int
     * }
     */
    private function tvFields(TmdbData $show): array
    {
        $posterPath = $show->nullableString('poster_path');
        $backdropPath = $show->nullableString('backdrop_path');
        $voteAverage = $show->float('vote_average');

        return [
            'id' => $show->int('id'),
            'name' => $show->string('name'),
            'original_name' => $show->string('original_name'),
            'episode_count' => $show->int('episode_count'),
            'first_air_date' => $show->nullableString('first_air_date'),
            'poster_path' => $posterPath,
            'backdrop_path' => $backdropPath,
            'vote_average' => $voteAverage,
            'vote_count' => $show->int('vote_count'),
            'popularity' => $show->float('popularity'),
            'adult' => $show->bool('adult'),
            'genre_ids' => $show->ints('genre_ids'),
            'origin_country' => $show->strings('origin_country'),
            'original_language' => $show->string('original_language'),
            'overview' => $show->string('overview'),
            'poster_url' => $this->imageUrlBuilder->build($posterPath, 'w342'),
            'backdrop_url' => $this->imageUrlBuilder->build($backdropPath, 'w780'),
            'first_air_year' => $this->yearExtractor->extractYear($show->nullableString('first_air_date')),
            'rating_percentage' => $this->ratingCalculator->calculatePercentage($voteAverage),
        ];
    }
}
