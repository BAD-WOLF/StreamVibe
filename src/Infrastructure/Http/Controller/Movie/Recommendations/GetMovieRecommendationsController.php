<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Movie\Recommendations;

use App\Application\Movie\DTO\Recommendations\Request\GetMovieRecommendationsRequest;
use App\Application\Movie\UseCase\Recommendations\GetMovieRecommendationsUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use App\Infrastructure\Http\Request\QueryText;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for getting movie recommendations
 *
 * GET /{_locale}/api/movies/{movieId}/recommendations?page=&language=
 *
 * NOTA (out/2026):
 * - Sem #[Route] aqui: a rota real é a operação do API Platform
 *   (GetMovieRecommendationsEntryPoint). O #[Route] que existia (sem path) registrava uma
 *   rota extra em "/" que ninguém usava.
 * - Sem try/catch: exceção de domínio (validação, não encontrado, falha
 *   do TMDB) segue para o ExceptionListener, que responde com o status
 *   certo (400/404/502/503). O catch (Exception) devolvia 500 para tudo,
 *   com a mensagem crua da exceção.
 * - A resposta sai pelo auto-mapping (mapToContentResponse -> GetMovieRecommendationsOutput),
 *   o mesmo modelo que o Swagger documenta.
 * - Aceita ?page= (antes a lista era sempre a página 1 do TMDB).
 */
#[AsController]
final class GetMovieRecommendationsController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Movie\UseCase\Recommendations\GetMovieRecommendationsUseCase $getMovieRecommendationsUseCase
     */
    public function __construct(
        private readonly GetMovieRecommendationsUseCase $getMovieRecommendationsUseCase,
    ) {
    }

    public function __invoke(int $movieId, Request $request): JsonResponse
    {
        $response = $this->getMovieRecommendationsUseCase->execute(
            new GetMovieRecommendationsRequest(
                movieId: $movieId,
                page: $request->query->getInt("page", 1),
                language: QueryText::optional($request, "language"),
            ),
        );

        return $this->mapToContentResponse($response);
    }
}
