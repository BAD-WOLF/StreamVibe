<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Movie\Images;

use App\Application\Movie\DTO\Images\Request\GetMovieImagesRequest;
use App\Application\Movie\UseCase\Images\GetMovieImagesUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use App\Infrastructure\Http\Request\QueryText;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for getting movie images (posters, backdrops, logos)
 *
 * GET /{_locale}/api/movies/{movieId}/images?language=
 *
 * NOTA (out/2026):
 * - Sem #[Route] aqui: a rota real é a operação do API Platform
 *   (GetMovieImagesEntryPoint). O #[Route] que existia (sem path) registrava uma
 *   rota extra em "/" que ninguém usava.
 * - Sem try/catch: exceção de domínio (validação, não encontrado, falha
 *   do TMDB) segue para o ExceptionListener, que responde com o status
 *   certo (400/404/502/503). O catch (Exception) devolvia 500 para tudo,
 *   com a mensagem crua da exceção.
 * - A resposta sai pelo auto-mapping (mapToContentResponse -> GetMovieImagesOutput),
 *   o mesmo modelo que o Swagger documenta.
 * - movieId <= 0 é validado no UseCase (RequestValidator, 400).
 */
#[AsController]
final class GetMovieImagesController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Movie\UseCase\Images\GetMovieImagesUseCase $getMovieImagesUseCase
     */
    public function __construct(
        private readonly GetMovieImagesUseCase $getMovieImagesUseCase,
    ) {
    }

    public function __invoke(int $movieId, Request $request): JsonResponse
    {
        $response = $this->getMovieImagesUseCase->execute(
            new GetMovieImagesRequest(
                movieId: $movieId,
                language: QueryText::optional($request, "language"),
            ),
        );

        return $this->mapToContentResponse($response);
    }
}
