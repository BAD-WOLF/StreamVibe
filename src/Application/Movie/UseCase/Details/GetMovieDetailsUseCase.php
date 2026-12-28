<?php

declare(strict_types=1);

namespace App\Application\Movie\UseCase\Details;

use App\Application\Movie\DTO\Details\Request\GetMovieDetailsRequest;
use App\Application\Movie\DTO\Details\Response\GetMovieDetailsResponse;
use App\Application\Movie\DTO\Details\Response\Model\BelongsToCollection;
use App\Application\Movie\DTO\Details\Response\Model\Genre;
use App\Application\Movie\DTO\Details\Response\Model\ProductionCompany;
use App\Application\Movie\DTO\Details\Response\Model\ProductionCountry;
use App\Application\Movie\DTO\Details\Response\Model\SpokenLanguage;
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
 * NOTA (ago/2026): fetchMovieCredits/Videos/Images/Recommendations/
 * Similar + seus processCredits/processVideos/processImages/
 * processImage/processMovieList foram removidos daqui. Cada um já tem
 * endpoint dedicado (GetMovieCreditsUseCase, GetMovieVideosUseCase,
 * etc.) fazendo sua própria chamada à TMDB. Manter as duas versões
 * causava: (1) toda chamada simples a GET /movies/{id} disparando uma
 * SEGUNDA chamada à TMDB por baixo dos panos (includeCredits era true
 * por default), e (2) elenco/equipe em formato DIFERENTE dependendo
 * de qual endpoint o cliente batesse (versão pobre aqui vs. versão
 * tipada em GetMovieCreditsUseCase). Esse UseCase agora só busca os
 * dados próprios do filme — mesmo comportamento da TMDB real sem
 * append_to_response.
 *
 * NOTA (out/2026): depende da porta MovieDatabaseGatewayInterface (não
 * mais do TmdbApiService) e não tem mais try/catch de HttpClient: filme
 * inexistente vira BusinessLogicException::notFound() (404) no próprio
 * adaptador. processMovieDetails() calcula só os derivados que o DTO
 * expõe (formatted_budget/formatted_revenue/genre_names/is_released eram
 * calculados e descartados pelo GetMovieDetailsResponse::success()) e
 * converte genres, belongs_to_collection, production_companies,
 * production_countries e spoken_languages nas classes de
 * DTO/Details/Response/Model — o mesmo JSON, agora tipado.
 *
 * @phpstan-import-type MovieDetails from GetMovieDetailsResponse
 */
final readonly class GetMovieDetailsUseCase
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
     * @param \App\Application\Movie\DTO\Details\Request\GetMovieDetailsRequest $request
     *
     * @return \App\Application\Movie\DTO\Details\Response\GetMovieDetailsResponse
     *
     * @throws \App\Domain\Exception\UserValidationException
     * @throws \App\Domain\Exception\BusinessLogicException
     * @throws \App\Domain\Exception\ExternalServiceException
     */
    public function execute(
        GetMovieDetailsRequest $request,
    ): GetMovieDetailsResponse {
        $this->requestValidator->validate(
            $request,
            "movie_details_request",
            ["movie_id" => $request->movieId],
        );

        $movieDetails = $this->movieDatabaseGateway->getMovieDetails(
            $request->movieId,
            $request->language,
        );

        if (!$movieDetails->has("id")) {
            $this->logger->warning("Movie not found in TMDB API", [
                "movie_id" => $request->movieId,
                "response_keys" => $movieDetails->names(),
            ]);

            throw BusinessLogicException::notFound("Movie", $request->movieId);
        }

        $processedDetails = $this->processMovieDetails($movieDetails);

        $this->logger->info("Movie details retrieved successfully", [
            "movie_id" => $request->movieId,
            "movie_title" => $processedDetails["title"],
        ]);

        return GetMovieDetailsResponse::success(
            movieDetails: $processedDetails,
            message: $this->translator->trans(
                "Movie details retrieved successfully",
            ),
        );
    }

    /**
     * Os campos do TMDB, com as listas e os objetos aninhados nas classes de
     * DTO/Details/Response/Model, e os derivados expostos pelo DTO.
     *
     * @param \App\Application\Shared\TmdbData $movie
     *
     * @return MovieDetails
     */
    private function processMovieDetails(TmdbData $movie): array
    {
        $collection = $movie->object("belongs_to_collection");
        $posterPath = $movie->nullableString("poster_path");
        $backdropPath = $movie->nullableString("backdrop_path");
        $runtime = $movie->nullableInt("runtime");
        $voteAverage = $movie->float("vote_average");

        return [
            "adult" => $movie->bool("adult"),
            "backdrop_path" => $backdropPath,
            "belongs_to_collection" => $collection === null ? null : new BelongsToCollection(
                id: $collection->int("id"),
                name: $collection->string("name"),
                poster_path: $collection->nullableString("poster_path"),
                backdrop_path: $collection->nullableString("backdrop_path"),
            ),
            "budget" => $movie->int("budget"),
            "genres" => array_map(
                static fn(TmdbData $genre): Genre => new Genre(
                    id: $genre->int("id"),
                    name: $genre->string("name"),
                ),
                $movie->objects("genres"),
            ),
            "homepage" => $movie->nullableString("homepage"),
            "id" => $movie->int("id"),
            "imdb_id" => $movie->nullableString("imdb_id"),
            "origin_country" => $movie->strings("origin_country"),
            "original_language" => $movie->string("original_language"),
            "original_title" => $movie->string("original_title"),
            "overview" => $movie->string("overview"),
            "popularity" => $movie->float("popularity"),
            "poster_path" => $posterPath,
            "production_companies" => array_map(
                static fn(TmdbData $company): ProductionCompany => new ProductionCompany(
                    id: $company->int("id"),
                    logo_path: $company->nullableString("logo_path"),
                    name: $company->string("name"),
                    origin_country: $company->string("origin_country"),
                ),
                $movie->objects("production_companies"),
            ),
            "production_countries" => array_map(
                static fn(TmdbData $country): ProductionCountry => new ProductionCountry(
                    iso_3166_1: $country->string("iso_3166_1"),
                    name: $country->string("name"),
                ),
                $movie->objects("production_countries"),
            ),
            "release_date" => $movie->string("release_date"),
            "revenue" => $movie->int("revenue"),
            "runtime" => $runtime,
            "spoken_languages" => array_map(
                static fn(TmdbData $language): SpokenLanguage => new SpokenLanguage(
                    english_name: $language->string("english_name"),
                    iso_639_1: $language->string("iso_639_1"),
                    name: $language->string("name"),
                ),
                $movie->objects("spoken_languages"),
            ),
            "status" => $movie->string("status"),
            "tagline" => $movie->nullableString("tagline"),
            "title" => $movie->string("title"),
            "video" => $movie->bool("video"),
            "vote_average" => $voteAverage,
            "vote_count" => $movie->int("vote_count"),
            "poster_url" => $this->imageUrlBuilder->build($posterPath, "w500"),
            "backdrop_url" => $this->imageUrlBuilder->build($backdropPath, "w1280"),
            "thumbnail_url" => $this->imageUrlBuilder->build($posterPath, "w342"),
            "release_year" => $this->yearExtractor->extractYear($movie->nullableString("release_date")),
            "rating_percentage" => $this->ratingCalculator->calculatePercentage($voteAverage),
            "formatted_runtime" => $this->formatRuntime($runtime),
        ];
    }

    /**
     * @param int|null $runtime minutos
     *
     * @return string|null "2h 16m", "2h" ou "45m"
     */
    private function formatRuntime(?int $runtime): ?string
    {
        if ($runtime === null || $runtime <= 0) {
            return null;
        }

        $hours = intdiv($runtime, 60);
        $minutes = $runtime % 60;

        return match (true) {
            $hours > 0 && $minutes > 0 => "{$hours}h {$minutes}m",
            $hours > 0 => "{$hours}h",
            default => "{$minutes}m",
        };
    }
}
