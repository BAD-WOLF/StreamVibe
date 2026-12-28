<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Account\Sessions\Revoke;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Account\Sessions\Revoke\Model\RevokeOwnSessionOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\SuccessResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\ApiPlatform\Shared\Routing\RouteRequirement;
use App\Infrastructure\Http\Controller\Account\Sessions\Revoke\RevokeOwnSessionController;

/**
 * DELETE /{_locale}/api/me/sessions/{sessionId} — encerra uma sessão da conta de quem
 * está logado (exige JWT).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o RevokeOwnSessionController, e o corpo de sucesso é o
 * RevokeOwnSessionOutput.
 *
 * Por ser DELETE, o corpo de sucesso é documentado à mão
 * (SuccessResponseSchema): o API Platform não o liga ao `output:` neste
 * método.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[
    ApiResource(
        operations: [
            new Delete(
                uriTemplate: '/me/sessions/{sessionId}',
                requirements: ['sessionId' => RouteRequirement::INTEGER],
                status: 200,
                controller: RevokeOwnSessionController::class,
                openapi: new Operation(
                    operationId: 'RevokeOwnSession',
                    tags: ['Account'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the session ended',
                            content: new SuccessResponseSchema(
                                data: ['session_id' => ['type' => 'integer', 'example' => 9]],
                                message: 'Session ended successfully',
                            ),
                        ),
                        400 => new Response(
                            description: 'Bad Request — sessionId is not a positive integer',
                            content: new ErrorResponseSchema(
                                type: 'user_validation_error',
                                message: 'Multiple validation errors occurred',
                                errors: ['Session ID: Session ID must be between 1 and 2147483647'],
                            ),
                        ),
                        401 => new Response(
                            description: 'Unauthorized — JWT missing, invalid or expired, or the account is blocked',
                            content: new UnauthorizedSchema(),
                        ),
                        404 => new Response(
                            description: 'Not Found — your account does not have this session: it is of another account, or it is over already',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'Session with ID 9 not found',
                            ),
                        ),
                    ],
                    summary: 'End one of your sessions',
                    description: 'Ends one of the sessions of GET /me/sessions, at once: its access token stops working too, and that browser needs a new login. Ending the current one is the same as logging out.',
                    parameters: [
                        new Parameter(
                            name: '_locale',
                            in: 'path',
                            description: ParameterSchema::LOCALE_DESCRIPTION,
                            required: true,
                            schema: ParameterSchema::LOCALE,
                        ),
                        new Parameter(
                            name: 'sessionId',
                            in: 'path',
                            description: 'Id of the session (sessions[].id in GET /me/sessions)',
                            required: true,
                            schema: ParameterSchema::SESSION_ID,
                        ),
                    ],
                ),
                output: RevokeOwnSessionOutput::class,
                errors: [],
                name: 'api_own_session_revoke',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class RevokeOwnSessionEntryPoint
{
}
