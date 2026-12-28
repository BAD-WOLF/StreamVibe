<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Admin\User\Session;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Admin\User\Session\Model\RevokeUserSessionOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\SuccessResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\ApiPlatform\Shared\Routing\RouteRequirement;
use App\Infrastructure\Http\Controller\Admin\User\Session\RevokeUserSessionController;

/**
 * DELETE /{_locale}/api/admin/users/{userId}/sessions/{sessionId} — encerra
 * uma sessão de uma conta, a de um navegador só (ROLE_ADMIN).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o RevokeUserSessionController, e o corpo de sucesso é o
 * RevokeUserSessionOutput.
 *
 * Por ser DELETE, o corpo de sucesso é documentado à mão
 * (SuccessResponseSchema): o API Platform não o liga ao `output:` neste
 * método.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
#[
    ApiResource(
        operations: [
            new Delete(
                uriTemplate: '/admin/users/{userId}/sessions/{sessionId}',
                requirements: [
                    'userId' => RouteRequirement::INTEGER,
                    'sessionId' => RouteRequirement::INTEGER,
                ],
                status: 200,
                controller: RevokeUserSessionController::class,
                openapi: new Operation(
                    operationId: 'AdminRevokeUserSession',
                    tags: ['Admin'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the session ended',
                            content: new SuccessResponseSchema(
                                data: [
                                    'user_id' => ['type' => 'integer', 'example' => 42],
                                    'session_id' => ['type' => 'integer', 'example' => 9],
                                ],
                                message: 'User session revoked successfully',
                            ),
                        ),
                        400 => new Response(
                            description: 'Bad Request — userId or sessionId is not a positive integer',
                            content: new ErrorResponseSchema(
                                type: 'user_validation_error',
                                message: 'Multiple validation errors occurred',
                                errors: ['User ID: User ID must be between 1 and 2147483647'],
                            ),
                        ),
                        401 => new Response(
                            description: 'Unauthorized — JWT missing, invalid or expired, or the account is blocked',
                            content: new UnauthorizedSchema(),
                        ),
                        403 => new Response(
                            description: 'Forbidden — the user of the JWT is not ROLE_ADMIN (http_error "Access Denied. The user doesn\'t have ROLE_ADMIN."); or the account is your own, or its role is not below yours (permission_denied_error)',
                            content: new ErrorResponseSchema(
                                type: 'permission_denied_error',
                                message: 'Only a role above ROLE_ADMIN can manage this account',
                            ),
                        ),
                        404 => new Response(
                            description: 'Not Found — no account with this id (user_not_found_error), or the account does not have this session (business_logic_error)',
                            content: new ErrorResponseSchema(
                                type: 'user_not_found_error',
                                message: 'User with ID 42 not found',
                            ),
                        ),
                    ],
                    summary: 'End one session of an account',
                    description: 'Ends one of the sessions listed in the details of the account, at once: its access token stops working too, and that browser needs a new login. Only accounts below your role (an owner: any other account).',
                    parameters: [
                        new Parameter(
                            name: '_locale',
                            in: 'path',
                            description: ParameterSchema::LOCALE_DESCRIPTION,
                            required: true,
                            schema: ParameterSchema::LOCALE,
                        ),
                        new Parameter(
                            name: 'userId',
                            in: 'path',
                            description: 'Id of the account',
                            required: true,
                            schema: ParameterSchema::USER_ID,
                        ),
                        new Parameter(
                            name: 'sessionId',
                            in: 'path',
                            description: 'Id of the session (sessions[].id in the details of the account)',
                            required: true,
                            schema: ParameterSchema::SESSION_ID,
                        ),
                    ],
                ),
                input: false,
                output: RevokeUserSessionOutput::class,
                errors: [],
                name: 'delete_admin_user_session',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class RevokeUserSessionEntryPoint
{
}
