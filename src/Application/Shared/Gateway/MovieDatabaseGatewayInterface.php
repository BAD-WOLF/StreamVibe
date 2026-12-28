<?php

declare(strict_types = 1);

namespace App\Application\Shared\Gateway;

use App\Application\Shared\TmdbData;

/**
 * Porta da camada Application para a base de filmes externa (TMDB — The
 * Movie Database). A implementação fica na Infrastructure
 * (App\Infrastructure\ExternalServices\TmdbApiService).
 *
 * NOTA (out/2026): antes cada UseCase dependia do TmdbApiService concreto
 * e das exceções do HttpClient (ClientExceptionInterface,
 * ServerExceptionInterface...), com o mesmo try/catch de ~40 linhas
 * repetido em 13 UseCases. Agora a dependência aponta para dentro (esta
 * interface) e quem conhece HTTP é só o adaptador, que traduz as falhas
 * para exceções de domínio:
 *
 * - 404 do TMDB                     -> BusinessLogicException::notFound() (404)
 * - outros 4xx (ex.: página > 500)  -> ExternalServiceException::clientError() (400)
 * - token recusado (401/403)        -> ExternalServiceException::serverError() (502)
 * - 429 (limite do TMDB)            -> ExternalServiceException::rateLimited() (503)
 * - 5xx/redirecionamento            -> ExternalServiceException::serverError() (502)
 * - JSON inválido                   -> ExternalServiceException::invalidResponse() (502)
 * - rede/DNS/timeout                -> ExternalServiceException::connectionFailed() (503)
 *
 * Os retornos são o JSON do próprio TMDB (TmdbData lê cada campo com o tipo
 * dele); cada UseCase transforma no DTO de resposta dele. $language é o código opcional do
 * TMDB (ex.: "pt-BR"); null deixa o TMDB usar o padrão dele (en-US).
 *
 * @throws \App\Domain\Exception\BusinessLogicException  em todos os métodos (recurso inexistente)
 * @throws \App\Domain\Exception\ExternalServiceException em todos os métodos (falha do TMDB)
 */
interface MovieDatabaseGatewayInterface
{
    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function searchMovies(
        string $query,
        int $page = 1,
        bool $includeAdult = false,
        ?string $language = null,
        ?string $region = null,
        ?int $year = null,
        ?int $primaryReleaseYear = null,
    ): TmdbData;

    /**
     * @param string $timeWindow "day" ou "week"
     *
     * @return \App\Application\Shared\TmdbData
     */
    public function getTrendingMovies(
        string $timeWindow,
        int $page = 1,
        ?string $language = null,
    ): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getPopularMovies(int $page = 1, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getTopRatedMovies(int $page = 1, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getNowPlayingMovies(int $page = 1, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getMovieDetails(int $movieId, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getMovieCredits(int $movieId, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getMovieImages(int $movieId, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getMovieVideos(int $movieId, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getSimilarMovies(
        int $movieId,
        int $page = 1,
        ?string $language = null,
    ): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getMovieRecommendations(
        int $movieId,
        int $page = 1,
        ?string $language = null,
    ): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getPersonDetails(int $personId, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getPersonMovieCredits(int $personId, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getPersonTvCredits(int $personId, ?string $language = null): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getPersonImages(int $personId): TmdbData;

    /**
     * @return \App\Application\Shared\TmdbData
     */
    public function getPersonExternalIds(int $personId): TmdbData;

    /**
     * Baixa uma imagem da CDN do TMDB (image.tmdb.org).
     *
     * @param string $size tamanho do TMDB (ex.: "w500", "original")
     * @param string $path caminho do arquivo, começando com "/"
     *
     * @return string conteúdo binário da imagem
     */
    public function getImage(string $size, string $path): string;
}
