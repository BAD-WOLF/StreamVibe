<?php

declare(strict_types = 1);

namespace App\Application\Person\UseCase\MovieCredits;

use App\Application\Person\DTO\MovieCredits\Request\GetPersonMovieCreditsRequest;
use App\Application\Person\DTO\MovieCredits\Response\GetPersonMovieCreditsResponse;
use App\Application\Person\DTO\MovieCredits\Response\Model\MovieCastCredit;
use App\Application\Person\DTO\MovieCredits\Response\Model\MovieCrewCredit;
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
 * Endpoint dedicado para créditos de filme de uma pessoa — separado de
 * GetPersonDetailsUseCase (ago/2026). Lógica de processamento idêntica
 * à que existia em GetPersonDetailsUseCase::processMovieCredits(), só
 * movida pra cá.
 *
 * NOTA (out/2026):
 * - Movido de UseCase/Credits/ para UseCase/MovieCredits/ (com os
 *   créditos de TV, "Credits" sozinho ficou ambíguo).
 * - Depende da porta MovieDatabaseGatewayInterface, não mais do
 *   TmdbApiService. Validação pelo RequestValidator.
 * - Erros viraram exceções (400 validação, 404 pessoa inexistente,
 *   502/503 TMDB); antes tudo virava failure() com status 400. O catch
 *   (Exception) genérico saiu.
 * - Cada item virou MovieCastCredit/MovieCrewCredit (mesmas chaves no
 *   JSON) e a resposta ganhou `person_id`. Os campos comuns de filme saem
 *   de movieFields(), em vez de dois arrays quase iguais.
 * - `language` é repassado ao TMDB.
 */
final readonly class GetPersonMovieCreditsUseCase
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
     * @param \App\Application\Person\DTO\MovieCredits\Request\GetPersonMovieCreditsRequest $request
     *
     * @return \App\Application\Person\DTO\MovieCredits\Response\GetPersonMovieCreditsResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\BusinessLogicException
     * @throws \App\Domain\Exception\ExternalServiceException
     */
    public function execute(
        GetPersonMovieCreditsRequest $request,
    ): GetPersonMovieCreditsResponse {
        $this->requestValidator->validate(
            $request,
            'person_movie_credits_request',
            ['person_id' => $request->personId],
        );

        $credits = $this->movieDatabaseGateway->getPersonMovieCredits(
            $request->personId,
            $request->language,
        );

        if (!$credits->has('id')) {
            $this->logger->warning('Person not found for movie credits lookup', [
                'person_id' => $request->personId,
            ]);

            throw BusinessLogicException::notFound('Person', $request->personId);
        }

        $cast = array_map(
            fn(TmdbData $movie): MovieCastCredit => new MovieCastCredit(
                ...$this->movieFields($movie),
                character: $movie->string('character'),
                credit_id: $movie->string('credit_id'),
                order: $movie->int('order'),
            ),
            $credits->objects('cast'),
        );

        $crew = array_map(
            fn(TmdbData $movie): MovieCrewCredit => new MovieCrewCredit(
                ...$this->movieFields($movie),
                job: $movie->string('job'),
                department: $movie->string('department'),
                credit_id: $movie->string('credit_id'),
            ),
            $credits->objects('crew'),
        );

        $this->logger->info('Person movie credits retrieved successfully', [
            'person_id' => $request->personId,
            'cast_count' => count($cast),
            'crew_count' => count($crew),
        ]);

        return GetPersonMovieCreditsResponse::success(
            personId: $credits->int('id'),
            cast: $cast,
            crew: $crew,
            message: $this->translator->trans(
                'Person movie credits retrieved successfully',
            ),
        );
    }

    /**
     * Campos de filme comuns a MovieCastCredit e MovieCrewCredit, como
     * argumentos nomeados.
     *
     * @param \App\Application\Shared\TmdbData $movie
     *
     * @return array{
     *     id: int, title: string, original_title: string, release_date: string|null, poster_path: string|null,
     *     backdrop_path: string|null, vote_average: float, vote_count: int, popularity: float, adult: bool,
     *     genre_ids: list<int>, original_language: string, overview: string, video: bool, poster_url: string|null,
     *     backdrop_url: string|null, release_year: int|null, rating_percentage: int
     * }
     */
    private function movieFields(TmdbData $movie): array
    {
        $posterPath = $movie->nullableString('poster_path');
        $backdropPath = $movie->nullableString('backdrop_path');
        $voteAverage = $movie->float('vote_average');

        return [
            'id' => $movie->int('id'),
            'title' => $movie->string('title'),
            'original_title' => $movie->string('original_title'),
            'release_date' => $movie->nullableString('release_date'),
            'poster_path' => $posterPath,
            'backdrop_path' => $backdropPath,
            'vote_average' => $voteAverage,
            'vote_count' => $movie->int('vote_count'),
            'popularity' => $movie->float('popularity'),
            'adult' => $movie->bool('adult'),
            'genre_ids' => $movie->ints('genre_ids'),
            'original_language' => $movie->string('original_language'),
            'overview' => $movie->string('overview'),
            'video' => $movie->bool('video'),
            'poster_url' => $this->imageUrlBuilder->build($posterPath, 'w342'),
            'backdrop_url' => $this->imageUrlBuilder->build($backdropPath, 'w780'),
            'release_year' => $this->yearExtractor->extractYear($movie->nullableString('release_date')),
            'rating_percentage' => $this->ratingCalculator->calculatePercentage($voteAverage),
        ];
    }
}
