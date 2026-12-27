<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Authentication\EmailVerification\Verify;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Application\Authentication\DTO\EmailVerification\Verify\Request\VerifyEmailRequest;
use App\Infrastructure\ApiPlatform\Authentication\EmailVerification\Verify\Model\VerifyEmailOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\Http\Controller\Authentication\EmailVerification\Verify\VerifyEmailController;

/**
 * POST /{_locale}/api/verify/email?expires=&id=&signature=&token= — confere
 * a assinatura do link do email de confirmação e a senha da conta, e a marca
 * como verificada.
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o VerifyEmailController; o corpo da requisição é a senha do
 * VerifyEmailRequest, e o de sucesso é o VerifyEmailOutput.
 *
 * - ROUTE_NAME: a rota para a qual o EmailVerifier gera o link assinado
 *   (e que o ValidateEmailVerificationLinkController reconstrói);
 * - LINK_PARAMETERS: os parâmetros de query do link — `id` (nosso) e
 *   `expires`, `signature` e `token` (do VerifyEmailBundle).
 *
 * NOTA (out/2026): criada quando a verificação saiu do
 * EmailVerificationController. Antes a rota era um #[Route] em
 * "/api/verify/email" — fora do prefixo /{_locale}/api, sem documentação
 * no Swagger e com um JSON de erro próprio. Agora segue o padrão das
 * outras rotas (e é pública pela regra de /verify no security.yaml). O
 * nome da rota (api_verify_email) é o mesmo de antes.
 *
 * NOTA (dez/2026): era GET, sem a senha. O endereço é o mesmo: um link
 * mandado antes continua valendo.
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/verify/email',
                status: 200,
                controller: VerifyEmailController::class,
                openapi: new Operation(
                    operationId: 'VerifyEmail',
                    tags: ['Authentication'],
                    responses: [
                        200 => new Response(
                            description: 'OK — email verified (already_verified is true when it was verified before; opening the link again is not an error)',
                        ),
                        400 => new Response(
                            description: 'Bad Request — invalid, expired or tampered link, a link of another account or of one that does not exist (invalid_verification_link_error); or a wrong or missing password (user_validation_error)',
                            content: new ErrorResponseSchema(
                                type: 'invalid_verification_link_error',
                                message: 'The link to verify your email has expired. Please request a new link.',
                            ),
                        ),
                        429 => new Response(
                            description: 'Too Many Requests — too many wrong passwords (the Retry-After header tells how many seconds to wait)',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'Too many wrong passwords: wait a few minutes and try again',
                            ),
                        ),
                    ],
                    summary: 'Verify the email address (confirmation link and password)',
                    description: 'Confirms the email of the account of the link sent by POST /register and POST /resend-verification. All query parameters come from the link and are covered by its signature. The password is the one of the registration: the link proves who owns the inbox, and the password who signed up. Who does not know it sets another with POST /reset-password, which also verifies the email.',
                    parameters: [
                        new Parameter(
                            name: '_locale',
                            in: 'path',
                            description: ParameterSchema::LOCALE_DESCRIPTION,
                            required: true,
                            schema: ParameterSchema::LOCALE,
                        ),
                        new Parameter(
                            name: 'expires',
                            in: 'query',
                            description: 'Expiration of the link (Unix timestamp)',
                            required: true,
                            schema: ['type' => 'integer'],
                        ),
                        new Parameter(
                            name: 'id',
                            in: 'query',
                            description: 'Id of the user',
                            required: true,
                            schema: ParameterSchema::USER_ID,
                        ),
                        new Parameter(
                            name: 'signature',
                            in: 'query',
                            description: 'Signature of the link',
                            required: true,
                            schema: ['type' => 'string'],
                        ),
                        new Parameter(
                            name: 'token',
                            in: 'query',
                            description: 'Token tied to the user id and email',
                            required: true,
                            schema: ['type' => 'string'],
                        ),
                    ],
                ),
                input: VerifyEmailRequest::class,
                output: VerifyEmailOutput::class,
                errors: [],
                name: self::ROUTE_NAME,
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class VerifyEmailEntryPoint {
    public const string ROUTE_NAME = 'api_verify_email';

    /**
     * @var list<string>
     */
    public const array LINK_PARAMETERS = ['expires', 'id', 'signature', 'token'];
}
