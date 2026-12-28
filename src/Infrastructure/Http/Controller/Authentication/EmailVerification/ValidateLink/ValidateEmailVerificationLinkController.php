<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Authentication\EmailVerification\ValidateLink;

use App\Application\Authentication\DTO\EmailVerification\ValidateLink\Request\ValidateEmailVerificationLinkRequest;
use App\Application\Authentication\UseCase\EmailVerification\ValidateLink\ValidateEmailVerificationLinkUseCase;
use App\Infrastructure\ApiPlatform\Shared\Trait\OutputMappingTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/**
 * Controller for checking a verification link without verifying the email
 *
 * GET /{_locale}/api/verify/email/validate?expires=&id=&signature=&token=
 *
 * Recebe os parâmetros do link do email e diz se ele ainda vale. Link inválido
 * ou expirado responde 200 com valid=false (é uma consulta, não uma ação). O
 * UseCase recebe a URL da requisição, como no VerifyEmailController: a
 * assinatura cobre os parâmetros, e não o endereço.
 *
 * NOTA (out/2026): era EmailVerificationController::validateVerificationToken()
 * (#[Route("/api/verify/email/validate")], fora do prefixo /{_locale}/api).
 * Esse método nunca validava de verdade: a assinatura cobria o endereço
 * do link (/api/verify/email), mas ele conferia a própria requisição
 * (/api/verify/email/validate) — a resposta era sempre valid=false.
 *
 * NOTA (dez/2026): não monta mais a URL do link: a assinatura deixou de cobrir o
 * endereço.
 */
#[AsController]
final class ValidateEmailVerificationLinkController extends AbstractController
{
    use OutputMappingTrait;

    /**
     * @param \App\Application\Authentication\UseCase\EmailVerification\ValidateLink\ValidateEmailVerificationLinkUseCase $validateEmailVerificationLinkUseCase
     */
    public function __construct(
        private readonly ValidateEmailVerificationLinkUseCase $validateEmailVerificationLinkUseCase,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $response = $this->validateEmailVerificationLinkUseCase->execute(
            new ValidateEmailVerificationLinkRequest(
                userId: $request->query->getInt("id"),
                signedUrl: $request->getUri(),
            ),
        );

        return $this->mapToJsonResponse(dto: $response, status: 200);
    }
}
