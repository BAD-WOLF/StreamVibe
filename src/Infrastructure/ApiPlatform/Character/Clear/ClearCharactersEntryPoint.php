<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Character\Clear;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Character\Clear\Model\ClearCharactersOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\SuccessResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\Character\Clear\ClearCharactersController;

/**
 * DELETE /{_locale}/api/owner/characters (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o ClearCharactersController.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Delete(
                uriTemplate: '/owner/characters',
                status: 200,
                controller: ClearCharactersController::class,
                openapi: new Operation(
                    operationId: 'OwnerClearCharacters',
                    tags: ['Characters'],
                    responses: [
                        200 => new Response(
                            description: 'OK — every character was removed',
                            content: new SuccessResponseSchema(
                                data: ['removed' => ['type' => 'integer', 'example' => 214]],
                                message: 'Characters removed successfully',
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
                        409 => new Response(
                            description: 'Conflict — this server cannot save the images (read-only disk, or PHP without the zip extension)',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'This server cannot save the characters: its disk is read-only or PHP has no zip extension',
                            ),
                        ),
                    ],
                    summary: 'Remove every character',
                    description: 'Deletes the images sent by the owner from the machine that runs the API. The audit log records it. ROLE_OWNER.',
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
                input: false,
                output: ClearCharactersOutput::class,
                errors: [],
                name: 'delete_owner_characters',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class ClearCharactersEntryPoint
{
}
