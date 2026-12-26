<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\Reset;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Setting\Reset\Model\ResetSettingOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\SuccessResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\ApiPlatform\Shared\Routing\RouteRequirement;
use App\Infrastructure\Http\Controller\Setting\Reset\ResetSettingController;

/**
 * DELETE /{_locale}/api/owner/settings/{name} — remove o override de uma
 * configuração (ROLE_OWNER): volta a valer o ambiente.
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o ResetSettingController, e o corpo de sucesso é o
 * ResetSettingOutput — documentado à mão (SuccessResponseSchema): nas
 * operações DELETE o API Platform não liga o Output ao Swagger.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[
    ApiResource(
        operations: [
            new Delete(
                uriTemplate: '/owner/settings/{name}',
                requirements: [
                    'name' => RouteRequirement::ENV_NAME,
                ],
                status: 200,
                controller: ResetSettingController::class,
                openapi: new Operation(
                    operationId: 'OwnerResetSetting',
                    tags: ['Settings'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the override was removed; the environment counts again from the next request',
                            content: new SuccessResponseSchema(
                                data: [
                                    'setting' => [
                                        'type' => 'object',
                                        'description' => 'The setting without the override, as in GET /owner/settings',
                                        'example' => ['name' => 'LOG_LEVEL', 'override' => null],
                                    ],
                                ],
                                message: 'Setting override removed successfully',
                            ),
                        ),
                        401 => new Response(
                            description: 'Unauthorized — JWT missing, invalid or expired, or the account is blocked',
                            content: new UnauthorizedSchema(),
                        ),
                        403 => new Response(
                            description: 'Forbidden — the user of the JWT is not ROLE_OWNER (http_error "Access Denied. The user doesn\'t have ROLE_OWNER.")',
                            content: new ErrorResponseSchema(
                                type: 'http_error',
                                message: 'Access Denied. The user doesn\'t have ROLE_OWNER.',
                            ),
                        ),
                        404 => new Response(
                            description: 'Not Found — no setting with this name',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'Setting with identifier "NOPE" not found',
                            ),
                        ),
                        409 => new Response(
                            description: 'Conflict — the setting has no override',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'This setting has no override',
                            ),
                        ),
                        422 => new Response(
                            description: 'Unprocessable Entity — the setting is read-only (changed only on the server)',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'Invalid operation: reset APP_SECRET (This setting can only be changed on the server)',
                            ),
                        ),
                    ],
                    summary: 'Remove the override of a setting',
                    description: 'Deletes the value saved in the database: the source of the environment marked `active` counts again, from the next request on. The audit log records it. On the server, `php bin/console app:setting:reset NAME` does the same — the way out when an override locks the panel. ROLE_OWNER.',
                    parameters: [
                        new Parameter(
                            name: '_locale',
                            in: 'path',
                            description: ParameterSchema::LOCALE_DESCRIPTION,
                            required: true,
                            schema: ParameterSchema::LOCALE,
                        ),
                        new Parameter(
                            name: 'name',
                            in: 'path',
                            description: 'Name of the environment variable (LOG_LEVEL, FRONT_API_URL...)',
                            required: true,
                            schema: ['type' => 'string', 'pattern' => '^' . RouteRequirement::ENV_NAME . '$'],
                        ),
                    ],
                ),
                input: false,
                output: ResetSettingOutput::class,
                errors: [],
                name: 'delete_owner_setting',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class ResetSettingEntryPoint {
}
