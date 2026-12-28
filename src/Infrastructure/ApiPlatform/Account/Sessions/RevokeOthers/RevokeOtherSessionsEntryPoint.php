<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Account\Sessions\RevokeOthers;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Account\Sessions\RevokeOthers\Model\RevokeOtherSessionsOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\SuccessResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\Account\Sessions\RevokeOthers\RevokeOtherSessionsController;

/**
 * DELETE /{_locale}/api/me/sessions — encerra as outras sessões da conta de quem está
 * logado (exige JWT). A dele continua aberta.
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o RevokeOtherSessionsController, e o corpo de sucesso é o
 * RevokeOtherSessionsOutput.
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
                uriTemplate: '/me/sessions',
                status: 200,
                controller: RevokeOtherSessionsController::class,
                openapi: new Operation(
                    operationId: 'RevokeOtherSessions',
                    tags: ['Account'],
                    responses: [
                        200 => new Response(
                            description: 'OK — every other session ended (0 when there was none)',
                            content: new SuccessResponseSchema(
                                data: ['revoked_sessions' => ['type' => 'integer', 'example' => 2]],
                                message: 'The other sessions ended successfully',
                            ),
                        ),
                        401 => new Response(
                            description: 'Unauthorized — JWT missing, invalid or expired, or the account is blocked',
                            content: new UnauthorizedSchema(),
                        ),
                    ],
                    summary: 'End your other sessions',
                    description: 'Ends every session of the account of the user of the JWT except the one of this very request, at once: for whoever left the account open on a computer of someone else. A JWT that does not come from a login ends them all.',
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
                output: RevokeOtherSessionsOutput::class,
                errors: [],
                name: 'api_own_sessions_revoke_others',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class RevokeOtherSessionsEntryPoint
{
}
