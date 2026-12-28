<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Account\Sessions\List;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Account\Sessions\List\Model\ListOwnSessionsOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\Account\Sessions\List\ListOwnSessionsController;

/**
 * GET /{_locale}/api/me/sessions — os navegadores em que a conta de quem está logado
 * está aberta (exige JWT).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o ListOwnSessionsController, e o corpo de sucesso é o
 * ListOwnSessionsOutput.
 *
 * NOTA (dez/2026): criado na segunda revisão da fase 2.
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/me/sessions',
                status: 200,
                controller: ListOwnSessionsController::class,
                openapi: new Operation(
                    operationId: 'ListOwnSessions',
                    tags: ['Account'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the open sessions of the account, the last used first',
                        ),
                        401 => new Response(
                            description: 'Unauthorized — JWT missing, invalid or expired, or the account is blocked',
                            content: new UnauthorizedSchema(),
                        ),
                    ],
                    summary: 'List your open sessions',
                    description: 'Each browser where the account of the user of the JWT is logged in: when it logged in, when it was last used, its IP address and what the browser says about itself. `current` is the id of the session of this very request (null for a JWT that does not come from a login).',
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
                output: ListOwnSessionsOutput::class,
                errors: [],
                name: 'api_own_sessions',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class ListOwnSessionsEntryPoint
{
}
