<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Character\Image;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Shared\Routing\RouteRequirement;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\Http\Controller\Character\Image\GetCharacterImageController;

/**
 * GET /{_locale}/api/characters/{name} (pública): a imagem em si.
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o GetCharacterImageController.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/characters/{name}',
                requirements: [
                    'name' => RouteRequirement::PATH_SEGMENT,
                ],
                status: 200,
                controller: GetCharacterImageController::class,
                openapi: new Operation(
                    operationId: 'GetCharacterImage',
                    tags: ['Characters'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the image itself (Content-Type image/webp)',
                        ),
                        404 => new Response(
                            description: 'Not Found — no character with this name',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'Character with identifier "0000.webp" not found',
                            ),
                        ),
                    ],
                    summary: 'Get the image of a character',
                    description: 'The image, up to 720 px. The name comes from its content, so the browser may keep it forever. Public.',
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
                            description: 'Name of the image, as in GET /characters',
                            required: true,
                            schema: ['type' => 'string'],
                        ),
                    ],
                ),
                output: false,
                errors: [],
                name: 'get_character_image',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class GetCharacterImageEntryPoint
{
}
