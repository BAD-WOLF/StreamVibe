<?php

declare(strict_types = 1);

namespace App\Application\Movie\Shared;

use App\Application\Movie\DTO\Shared\Response\Model\MovieListItem;
use App\Application\Shared\DateYearExtractor;
use App\Application\Shared\RatingPercentageCalculator;
use App\Application\Shared\TmdbData;
use App\Application\Shared\TmdbImageUrlBuilder;
use App\Domain\Exception\ExternalServiceException;

/**
 * Converte um filme de lista do TMDB (busca, tendência, populares, mais
 * bem avaliados, em cartaz, similares e recomendações) no item que a API
 * devolve em `data.movies` (MovieListItem).
 *
 * NOTA (out/2026): era o MovieSearchResultMapper (extraído antes de
 * SearchMoviesUseCase::processMovieResults()). Similar e Recommendations
 * tinham cada um uma cópia privada de processMovieList(), com menos
 * campos e tamanhos de imagem diferentes (w342/w780). Agora os 7 endpoints
 * de lista usam este mapper, então o item de filme é o mesmo em toda a
 * API. O nome mudou porque deixou de ser só da busca.
 *
 * - mapOne() devolve um MovieListItem (antes um array com as mesmas
 *   chaves): o item ganhou tipo e documentação no Swagger.
 * - formatted_overview passou a cortar com mb_substr(): substr() conta
 *   bytes e podia partir um caractere acentuado ao meio, gerando UTF-8
 *   inválido — e aí o json_encode da resposta falha (500). Com `language`
 *   agora chegando ao TMDB (ex.: pt-BR), sinopse acentuada é o caso comum.
 */
final readonly class MovieListItemMapper
{
    private const int OVERVIEW_MAX_LENGTH = 250;

    /**
     * @param \App\Application\Shared\TmdbImageUrlBuilder        $imageUrlBuilder
     * @param \App\Application\Shared\DateYearExtractor          $yearExtractor
     * @param \App\Application\Shared\RatingPercentageCalculator $ratingCalculator
     */
    public function __construct(
        private TmdbImageUrlBuilder $imageUrlBuilder,
        private DateYearExtractor $yearExtractor,
        private RatingPercentageCalculator $ratingCalculator,
    ) {
    }

    /**
     * Converte uma resposta paginada do TMDB (page, results, total_pages,
     * total_results) numa MovieListPage.
     *
     * @param \App\Application\Shared\TmdbData $payload       resposta do TMDB
     * @param int                              $requestedPage página pedida (usada se o TMDB não devolver "page")
     * @param string                           $source        nome do endpoint do TMDB, para a mensagem de erro
     * @param array<string, mixed>             $context       dados extras para o contexto do erro
     *
     * @return \App\Application\Movie\Shared\MovieListPage
     *
     * @throws \App\Domain\Exception\ExternalServiceException quando falta o array "results"
     */
    public function mapPage(
        TmdbData $payload,
        int $requestedPage,
        string $source,
        array $context = [],
    ): MovieListPage {
        if (!$payload->hasList('results')) {
            throw ExternalServiceException::invalidResponse(
                $source,
                "Response missing 'results' array",
                $context + ['response_keys' => $payload->names()],
            );
        }

        $movies = $this->mapList($payload->objects('results'));

        return new MovieListPage(
            movies: $movies,
            page: $payload->nullableInt('page') ?? $requestedPage,
            totalPages: $payload->nullableInt('total_pages') ?? 1,
            totalResults: $payload->nullableInt('total_results') ?? count($movies),
        );
    }

    /**
     * @param list<\App\Application\Shared\TmdbData> $movies
     *
     * @return list<\App\Application\Movie\DTO\Shared\Response\Model\MovieListItem>
     */
    public function mapList(array $movies): array
    {
        return array_map($this->mapOne(...), $movies);
    }

    /**
     * @param \App\Application\Shared\TmdbData $movie
     *
     * @return \App\Application\Movie\DTO\Shared\Response\Model\MovieListItem
     */
    public function mapOne(TmdbData $movie): MovieListItem
    {
        $posterPath = $movie->nullableString('poster_path');
        $backdropPath = $movie->nullableString('backdrop_path');
        $voteAverage = $movie->float('vote_average');

        return new MovieListItem(
            id: $movie->int('id'),
            title: $movie->string('title'),
            original_title: $movie->string('original_title'),
            overview: $movie->string('overview'),
            release_date: $movie->nullableString('release_date'),
            poster_path: $posterPath,
            backdrop_path: $backdropPath,
            vote_average: $voteAverage,
            vote_count: $movie->int('vote_count'),
            popularity: $movie->float('popularity'),
            genre_ids: $movie->ints('genre_ids'),
            adult: $movie->bool('adult'),
            video: $movie->bool('video'),
            original_language: $movie->string('original_language'),
            poster_url: $this->imageUrlBuilder->build($posterPath, 'w500'),
            backdrop_url: $this->imageUrlBuilder->build($backdropPath, 'w1280'),
            thumbnail_url: $this->imageUrlBuilder->build($posterPath, 'w342'),
            rating_percentage: $this->ratingCalculator->calculatePercentage($voteAverage),
            release_year: $this->yearExtractor->extractYear($movie->nullableString('release_date')),
            formatted_overview: $this->formatOverview($movie->nullableString('overview')),
        );
    }

    /**
     * @param string|null $overview
     *
     * @return string|null a sinopse, cortada em OVERVIEW_MAX_LENGTH caracteres com "..."
     */
    private function formatOverview(?string $overview): ?string
    {
        if ($overview === null || $overview === '') {
            return null;
        }

        if (mb_strlen($overview) > self::OVERVIEW_MAX_LENGTH) {
            return mb_substr($overview, 0, self::OVERVIEW_MAX_LENGTH - 3).'...';
        }

        return $overview;
    }
}
