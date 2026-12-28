<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\Update;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Application\Setting\DTO\Update\Request\UpdateSettingRequest;
use App\Infrastructure\ApiPlatform\Setting\Update\Model\UpdateSettingOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\ApiPlatform\Shared\Routing\RouteRequirement;
use App\Infrastructure\Http\Controller\Setting\Update\UpdateSettingController;

/**
 * POST /{_locale}/api/owner/settings/{name} — grava o override de uma
 * configuração (ROLE_OWNER). Corpo: {"value": "debug"}.
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o UpdateSettingController, e o corpo de sucesso é o
 * UpdateSettingOutput.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/owner/settings/{name}',
                requirements: [
                    'name' => RouteRequirement::ENV_NAME,
                ],
                status: 200,
                controller: UpdateSettingController::class,
                openapi: new Operation(
                    operationId: 'OwnerUpdateSetting',
                    tags: ['Settings'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the override was saved; it counts from the next request',
                        ),
                        400 => new Response(
                            description: 'Bad Request — no "value" in the body, a value that does not fit the format of the setting, one that would lock the panel out (a CORS_ALLOW_ORIGIN that does not allow the origin of the page, JWT_REFRESH_COOKIE_SECURE on an API without HTTPS), or one that does not work: a MAILER_DSN whose server refuses the connection or the login, a TMDB_TOKEN that TMDB refuses',
                            content: new ErrorResponseSchema(
                                type: 'user_validation_error',
                                message: 'Multiple validation errors occurred',
                                errors: ['Value: Use one of: debug, info, notice, warning, error, critical, alert, emergency'],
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
                            description: 'Conflict — the override already has this value, or someone else saved it at the same moment',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'This setting already has this value',
                            ),
                        ),
                        422 => new Response(
                            description: 'Unprocessable Entity — the setting is read-only (changed only on the server)',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'Invalid operation: APP_SECRET (This setting can only be changed on the server)',
                            ),
                        ),
                    ],
                    summary: 'Override a setting',
                    description: 'Saves a value for the setting in the database: it wins over the .env files, the vault and the variables of the server, from the next request on. The value is always text, as in a .env file ("true", "info", "https://..."); an empty text is accepted when the setting allows it. Secrets are saved encrypted and never come back. The audit log records the change (without the value of a secret). ROLE_OWNER.',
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
                            schema: ['type' => 'string', 'pattern' => '^'.RouteRequirement::ENV_NAME.'$'],
                        ),
                    ],
                ),
                input: UpdateSettingRequest::class,
                output: UpdateSettingOutput::class,
                errors: [],
                name: 'post_owner_setting',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class UpdateSettingEntryPoint
{
}
