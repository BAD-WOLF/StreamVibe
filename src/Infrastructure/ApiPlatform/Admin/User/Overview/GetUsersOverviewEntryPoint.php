<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Admin\User\Overview;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Admin\User\Overview\Model\GetUsersOverviewOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\Admin\User\Overview\GetUsersOverviewController;

/**
 * GET /{_locale}/api/admin/users/overview — quantas contas em cada estado
 * (ROLE_ADMIN).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o GetUsersOverviewController, e o corpo de sucesso é o
 * GetUsersOverviewOutput.
 *
 * NOTA (dez/2026): criado na revisão da fase 2.
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/admin/users/overview',
                status: 200,
                controller: GetUsersOverviewController::class,
                openapi: new Operation(
                    operationId: 'AdminUsersOverview',
                    tags: ['Admin'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the counts',
                        ),
                        401 => new Response(
                            description: 'Unauthorized — JWT missing, invalid or expired, or the account is blocked',
                            content: new UnauthorizedSchema(),
                        ),
                        403 => new Response(
                            description: 'Forbidden — the user of the JWT is not ROLE_ADMIN (http_error "Access Denied. The user doesn\'t have ROLE_ADMIN.")',
                            content: new ErrorResponseSchema(
                                type: 'http_error',
                                message: 'Access Denied. The user doesn\'t have ROLE_ADMIN.',
                            ),
                        ),
                    ],
                    summary: 'Count the accounts',
                    description: 'How many accounts there are, in which state and with which role, how many are new and how many logged in recently (7 and 30 days), and how many sessions are open.',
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
                output: GetUsersOverviewOutput::class,
                errors: [],
                name: 'get_admin_users_overview',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class GetUsersOverviewEntryPoint {
}
