<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Authentication\ResetPassword\Solicitation;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Application\Authentication\DTO\ResetPassword\Solicitation\Request\RequestPasswordResetRequest;
use App\Infrastructure\ApiPlatform\Authentication\ResetPassword\Solicitation\Model\RequestPasswordResetOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\Http\Controller\Authentication\ResetPassword\Solicitation\RequestPasswordResetController;

/**
 * POST /{_locale}/api/reset-password — manda por email o link para trocar
 * a senha.
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o RequestPasswordResetController; o corpo da requisição é o
 * RequestPasswordResetRequest e o de sucesso é o
 * RequestPasswordResetOutput.
 *
 * NOTA (out/2026):
 * - Era Auth/ResetPassword/Solicitation/SolicitationEntryPoint;
 *   renomeado para espelhar o RequestPasswordResetUseCase.
 * - input: o próprio RequestPasswordResetRequest, no lugar do
 *   Model/SolicitationInput.
 * - Erros no formato real do ExceptionListener (ErrorResponseSchema), no
 *   lugar de BadRequestSchema, ForbiddenSchema, ValidationErrorSchema,
 *   TooManyRequestsSchema e InternalServerErrorSchema. Saíram o 422 (o
 *   pedido nunca o devolve) e o 500; entrou o 503 (falha no envio do
 *   email, que antes era engolida e respondia 200).
 *
 * NOTA (dez/2026): a mesma resposta (202) para qualquer email; saiu o 403 da
 * conta sem confirmar (a troca de senha também confirma o email).
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/reset-password',
                status: 202,
                controller: RequestPasswordResetController::class,
                openapi: new Operation(
                    operationId: 'ResetPasswordSolicitation',
                    tags: ['Authentication'],
                    responses: [
                        202 => new Response(
                            description: 'Accepted — if the address has an account, the link goes by email. The answer is the same for every address, with or without an account.',
                        ),
                        400 => new Response(
                            description: 'Bad Request — invalid email or a body that is not a JSON object',
                            content: new ErrorResponseSchema(
                                type: 'user_validation_error',
                                message: 'Multiple validation errors occurred',
                                errors: ['Email: Please provide a valid email address'],
                            ),
                        ),
                        429 => new Response(
                            description: 'Too Many Requests — too many emails asked for this address, or from this IP, in the last hour (the Retry-After header tells how many seconds to wait)',
                            content: new ErrorResponseSchema(
                                type: 'rate_limit_exceeded_error',
                                message: 'Too many emails requested. Wait a while and try again.',
                            ),
                        ),
                        503 => new Response(
                            description: 'Service Unavailable — the mail server is not answering (for any address)',
                            content: new ErrorResponseSchema(
                                type: 'email_delivery_error',
                                message: 'Email delivery failed. Please try again later or contact support.',
                            ),
                        ),
                    ],
                    summary: 'Request a password reset link',
                    description: 'Sends an email with the link to set a new password (the link opens the frontend, which then calls GET /reset-password/status/{token} and POST /reset-password/confirm). An account that has not verified its email gets it too: setting the password with the link also verifies the email.',
                    parameters: [
                        new Parameter(
                            name: '_locale',
                            in: 'path',
                            description: ParameterSchema::LOCALE_DESCRIPTION,
                            required: true,
                            schema: ParameterSchema::LOCALE,
                        ),
                    ],
                ),
                input: RequestPasswordResetRequest::class,
                output: RequestPasswordResetOutput::class,
                errors: [],
                name: 'post_reset_password_solicitation',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class RequestPasswordResetEntryPoint {
}
