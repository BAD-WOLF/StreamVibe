<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Character\List;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Character\List\Model\ListCharactersOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\Http\Controller\Character\List\ListCharactersController;

/**
 * GET /{_locale}/api/characters (pública).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o ListCharactersController.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/characters',
                status: 200,
                controller: ListCharactersController::class,
                openapi: new Operation(
                    operationId: 'ListCharacters',
                    tags: ['Characters'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the names of the images',
                        ),
                    ],
                    summary: 'List the characters',
                    description: 'The images that decorate the screens of the front, sent by the owner: the name of each one, for GET /characters/{name}. Empty when there are none. Public: they show on the login page too.',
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
                output: ListCharactersOutput::class,
                errors: [],
                name: 'get_characters',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class ListCharactersEntryPoint
{
}
