<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\ExternalServices;

use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\ExternalServiceException;
use App\Infrastructure\ExternalServices\TmdbAnswerCache;
use App\Infrastructure\ExternalServices\TmdbApiService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

/**
 * TmdbApiService (adaptador da MovieDatabaseGatewayInterface) com um
 * HttpClient falso: a URL e a query que vão para o TMDB e a tradução de
 * cada falha do TMDB para a exceção de domínio (e daí para o status da
 * nossa API).
 *
 * NOTA (out/2026): criado junto com a tradução de erros no adaptador. Não
 * havia teste nenhum desses caminhos — e era por eles que os erros do
 * TMDB chegavam ao cliente como 500. Este teste não usa rede.
 */
final class TmdbApiServiceTest extends TestCase
{
    public function testSendsTheTokenAndTheLanguage(): void
    {
        $response = new MockResponse('{"id": 550, "title": "Fight Club"}');

        $data = $this->service($response)->getMovieDetails(550, "pt-BR");

        self::assertSame([550, "Fight Club"], [$data->int("id"), $data->string("title")]);
        self::assertSame("GET", $response->getRequestMethod());
        self::assertSame("https://api.themoviedb.org/3/movie/550?language=pt-BR", $response->getRequestUrl());
        self::assertContains("Authorization: Bearer test-token", $response->getRequestOptions()["headers"]);
    }

    public function testOptionalParametersOnlyGoWhenGiven(): void
    {
        $response = new MockResponse('{"page": 1, "results": []}');

        $this->service($response)->searchMovies("batman");

        self::assertSame(
            "https://api.themoviedb.org/3/search/movie?query=batman&page=1&include_adult=false",
            $response->getRequestUrl(),
        );
    }

    /**
     * NOTA (dez/2026): a resposta fica no Redis (TmdbAnswerCache) por alguns
     * minutos. O idioma e a página fazem parte da pergunta, e um erro não fica.
     */
    public function testTheSameQuestionIsAskedOnce(): void
    {
        $service = $this->service([
            new MockResponse('{"page": 1, "results": [], "total_results": 1}'),
            new MockResponse('{"page": 1, "results": [], "total_results": 2}'),
            new MockResponse('{"page": 2, "results": [], "total_results": 3}'),
            new MockResponse("{}", ["http_code" => 503]),
            new MockResponse('{"id": 550}'),
        ], "300");

        self::assertSame(1, $service->getPopularMovies(1, "pt-BR")->int("total_results"));
        self::assertSame(1, $service->getPopularMovies(1, "pt-BR")->int("total_results"), "the second time comes from the cache");
        self::assertSame(2, $service->getPopularMovies(1, "en")->int("total_results"), "another language");
        self::assertSame(3, $service->getPopularMovies(2, "pt-BR")->int("total_results"), "another page");

        try {
            $service->getMovieDetails(550);
            self::fail("TMDB was down");
        } catch (ExternalServiceException) {
            self::assertSame(550, $service->getMovieDetails(550)->int("id"), "an error is not kept");
        }
    }

    /**
     * region, year e primary_release_year eram aceitos pela API e nunca
     * chegavam ao TMDB.
     */
    public function testSearchSendsRegionAndYears(): void
    {
        $response = new MockResponse('{"page": 2, "results": []}');

        $this->service($response)->searchMovies("batman", 2, true, "pt-BR", "BR", 2008, 2008);

        self::assertSame(
            "https://api.themoviedb.org/3/search/movie?query=batman&page=2&include_adult=true&language=pt-BR&region=BR&year=2008&primary_release_year=2008",
            $response->getRequestUrl(),
        );
    }

    public function testMissingMovieIsA404(): void
    {
        $service = $this->service(new MockResponse('{"status_code": 34}', ["http_code" => 404]));

        try {
            $service->getMovieDetails(999999999);
            self::fail("A 404 from TMDB should become a domain exception");
        } catch (BusinessLogicException $exception) {
            self::assertSame(404, $exception->getCode());
            self::assertSame('Movie with identifier "999999999" not found', $exception->getMessage());
        }
    }

    public function testMissingImageIsA404(): void
    {
        $service = $this->service(new MockResponse("", ["http_code" => 404]));

        $this->expectException(BusinessLogicException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessageIsOrContains('Image with identifier "/abc.jpg" not found');

        $service->getImage("w500", "/abc.jpg");
    }

    public function testImageBytesComeBackAsTheyAre(): void
    {
        $response = new MockResponse("\x89PNG\r\n\x1a\nbytes");

        self::assertSame("\x89PNG\r\n\x1a\nbytes", $this->service($response)->getImage("w92", "/abc.png"));
        self::assertSame("https://image.tmdb.org/t/p/w92/abc.png", $response->getRequestUrl());
    }

    /**
     * @return iterable<string, array{\Symfony\Component\HttpClient\Response\MockResponse, int, string}>
     */
    public static function failureProvider(): iterable
    {
        yield "token rejected (401)" => [new MockResponse("{}", ["http_code" => 401]), 502, "server_error"];
        yield "forbidden (403)" => [new MockResponse("{}", ["http_code" => 403]), 502, "server_error"];
        yield "other client error (422)" => [new MockResponse("{}", ["http_code" => 422]), 400, "client_error"];
        yield "server error (500)" => [new MockResponse("{}", ["http_code" => 500]), 502, "server_error"];
        yield "invalid JSON" => [new MockResponse("<html>not json</html>"), 502, "invalid_response"];
        yield "network error" => [new MockResponse("", ["error" => "Could not resolve host"]), 503, "connection_failed"];
    }

    #[DataProvider("failureProvider")]
    public function testFailuresBecomeExternalServiceErrors(MockResponse $response, int $status, string $errorType): void
    {
        try {
            $this->service($response)->getPopularMovies();
            self::fail("The failure should become a domain exception");
        } catch (ExternalServiceException $exception) {
            self::assertSame($status, $exception->getCode());
            self::assertSame($errorType, $exception->getContext()["error_type"]);
        } catch (Throwable $exception) {
            self::fail(sprintf("Expected ExternalServiceException, got %s", $exception::class));
        }
    }

    public function testRateLimitIsA503WithRetryAfter(): void
    {
        $service = $this->service(new MockResponse("{}", [
            "http_code" => 429,
            "response_headers" => ["Retry-After: 7"],
        ]));

        try {
            $service->getPopularMovies();
            self::fail("A 429 from TMDB should become a domain exception");
        } catch (ExternalServiceException $exception) {
            self::assertSame(503, $exception->getCode());
            self::assertSame("rate_limited", $exception->getContext()["error_type"]);
            self::assertSame(7, $exception->getContext()["retry_after"]);
        }
    }

    /**
     * NOTA (nov/2026): a conferência do TMDB do painel do sistema
     * (MovieDatabaseProbeInterface::probe()).
     */
    public function testTheProbeChecksTheTokenOnTheAuthenticationEndpoint(): void
    {
        $response = new MockResponse('{"success": true, "status_code": 1, "status_message": "Success."}');

        $status = $this->service($response)->probe();

        self::assertTrue($status->reachable);
        self::assertSame(200, $status->statusCode);
        self::assertNull($status->error);
        self::assertIsFloat($status->latencyMs);
        self::assertGreaterThanOrEqual(0.0, $status->latencyMs);
        self::assertSame("https://api.themoviedb.org/3/authentication", $response->getRequestUrl());
        self::assertContains("Authorization: Bearer test-token", $response->getRequestOptions()["headers"]);
        self::assertSame(5.0, $response->getRequestOptions()["timeout"]);
    }

    /**
     * NOTA (dez/2026): a chave que o owner digitou, antes de ela valer.
     */
    public function testTheProbeCanCheckAnotherToken(): void
    {
        $response = new MockResponse("{}", ["http_code" => 401]);

        $status = $this->service($response)->probe("another-token");

        self::assertSame(401, $status->statusCode);
        self::assertContains("Authorization: Bearer another-token", $response->getRequestOptions()["headers"]);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function probeAnswerProvider(): iterable
    {
        yield "token rejected" => [401, "Authentication rejected by TMDB (check TMDB_TOKEN)"];
        yield "forbidden" => [403, "Authentication rejected by TMDB (check TMDB_TOKEN)"];
        yield "rate limited" => [429, "Rate limited by TMDB"];
        yield "down" => [503, "TMDB answered with HTTP 503"];
    }

    #[DataProvider("probeAnswerProvider")]
    public function testTheProbeReportsAnAnswerThatIsNotOk(int $httpCode, string $error): void
    {
        $status = $this->service(new MockResponse("{}", ["http_code" => $httpCode]))->probe();

        self::assertTrue($status->reachable, "TMDB answered");
        self::assertSame([$httpCode, $error], [$status->statusCode, $status->error]);
    }

    public function testTheProbeWithoutAnAnswerIsNotReachable(): void
    {
        $status = $this->service(new MockResponse("", ["error" => "Could not resolve host: api.themoviedb.org"]))->probe();

        self::assertFalse($status->reachable);
        self::assertSame([null, null], [$status->latencyMs, $status->statusCode]);
        self::assertStringContainsString("Could not resolve host", (string) $status->error);
    }

    /**
     * NOTA (dez/2026): o HttpClient devolve o status 0 quando a conexão cai
     * antes da resposta, e o painel dizia "TMDB respondeu HTTP 0".
     */
    public function testTheProbeWithoutAnHttpStatusIsNotReachable(): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $response->method("getStatusCode")->willReturn(0);
        $response->method("getInfo")->willReturn(null);
        $client = $this->createStub(HttpClientInterface::class);
        $client->method("request")->willReturn($response);

        $status = $this->service($client)->probe();

        self::assertFalse($status->reachable);
        self::assertSame([null, null, "No answer from TMDB"], [$status->latencyMs, $status->statusCode, $status->error]);
    }

    /**
     * @param HttpClientInterface|MockResponse|list<MockResponse> $tmdb           as respostas do TMDB, na ordem, ou o cliente
     * @param string                                              $secondsInCache
     */
    private function service(HttpClientInterface|MockResponse|array $tmdb, string $secondsInCache = "0"): TmdbApiService
    {
        $pool = new ArrayAdapter();

        return new TmdbApiService(
            $tmdb instanceof HttpClientInterface ? $tmdb : new MockHttpClient($tmdb),
            new NullLogger(),
            new TmdbAnswerCache(static fn(): ArrayAdapter => $pool, new NullLogger(), $secondsInCache),
            "test-token",
        );
    }
}
