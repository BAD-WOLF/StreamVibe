<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\List;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Setting\List\Model\ListSettingsOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\Setting\List\ListSettingsController;

/**
 * GET /{_locale}/api/owner/settings — as configurações da aplicação, com
 * o override do owner e as fontes do ambiente (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o ListSettingsController, e o corpo de sucesso é o
 * ListSettingsOutput.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/owner/settings',
                status: 200,
                controller: ListSettingsController::class,
                openapi: new Operation(
                    operationId: 'OwnerListSettings',
                    tags: ['Settings'],
                    responses: [
                        200 => new Response(
                            description: 'OK — every setting of the catalog, in the order of the panel',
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
                    ],
                    summary: 'List the settings',
                    description: 'Each environment variable of the panel: its group and format, whether it is a secret, whether the owner can override it, the override saved in the database (it wins over the environment) and the sources of the environment, from the strongest to the weakest — "server" (a real variable of the server), the .env files (or .env.local.php), "vault" (the Symfony secrets) and "default" — with `active` on the one the environment uses. Secrets never show their value: only a fingerprint (the same for the same value in this installation), and a DSN with the user/password replaced by ***. ROLE_OWNER.',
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
                output: ListSettingsOutput::class,
                errors: [],
                name: 'get_owner_settings',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class ListSettingsEntryPoint
{
}
