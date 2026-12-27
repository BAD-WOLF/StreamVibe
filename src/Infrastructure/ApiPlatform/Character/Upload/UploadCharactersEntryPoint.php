<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Character\Upload;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Character\Upload\Model\UploadCharactersOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\Character\Upload\UploadCharactersController;
use ArrayObject;

/**
 * POST /{_locale}/api/owner/characters (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o UploadCharactersController.
 *
 * NOTA (dez/2026): criado com o envio das personagens pelo painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/owner/characters',
                inputFormats: ['multipart' => ['multipart/form-data']],
                status: 200,
                controller: UploadCharactersController::class,
                openapi: new Operation(
                    operationId: 'OwnerUploadCharacters',
                    tags: ['Characters'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the images of the zip are on the screens',
                        ),
                        400 => new Response(
                            description: 'Bad Request — no file, a file that is not a zip or is larger than the server accepts, or a zip without images',
                            content: new ErrorResponseSchema(
                                type: 'user_validation_error',
                                message: 'Multiple validation errors occurred',
                                errors: ['File: There is no image in this zip'],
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
                    summary: 'Upload characters in a zip',
                    description: 'Unpacks a .zip of any name and adds every image in it (PNG, JPEG, WebP or GIF, in any folder) to the characters of the front. Each one is checked against the checksum the zip carries and saved again as WebP of up to 720 px, on the machine that runs the API. Repeated images are kept once, damaged ones are not saved (they are counted in `damaged`), and other files are ignored. The audit log records it. ROLE_OWNER.',
                    parameters: [
                        new Parameter(
                            name: '_locale',
                            in: 'path',
                            description: ParameterSchema::LOCALE_DESCRIPTION,
                            required: true,
                            schema: ParameterSchema::LOCALE,
                        ),
                    ],
                    requestBody: new RequestBody(
                        description: 'The zip',
                        content: new ArrayObject([
                            'multipart/form-data' => [
                                'schema' => [
                                    'type' => 'object',
                                    'required' => ['file'],
                                    'properties' => ['file' => ['type' => 'string', 'format' => 'binary']],
                                ],
                            ],
                        ]),
                        required: true,
                    ),
                ),
                input: false,
                output: UploadCharactersOutput::class,
                errors: [],
                deserialize: false,
                name: 'post_owner_characters',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class UploadCharactersEntryPoint {
}
