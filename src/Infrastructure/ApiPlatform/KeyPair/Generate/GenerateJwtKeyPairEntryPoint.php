<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Generate;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Application\KeyPair\DTO\Generate\Request\GenerateJwtKeyPairRequest;
use App\Infrastructure\ApiPlatform\KeyPair\Generate\Model\GenerateJwtKeyPairOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\KeyPair\Generate\GenerateJwtKeyPairController;

/**
 * POST /{_locale}/api/owner/jwt-keys/generate (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o GenerateJwtKeyPairController, e o corpo de sucesso é o
 * GenerateJwtKeyPairOutput.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/owner/jwt-keys/generate',
                status: 200,
                controller: GenerateJwtKeyPairController::class,
                openapi: new Operation(
                    operationId: 'OwnerGenerateJwtKeyPair',
                    tags: ['Key pairs'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the new key pair is in use',
                        ),
                        400 => new Response(
                            description: 'Bad Request — "password" missing or wrong',
                            content: new ErrorResponseSchema(
                                type: 'user_validation_error',
                                message: 'Multiple validation errors occurred',
                                errors: ['Password: This is not the password of your account'],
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
                            description: 'Conflict — the disk of the server does not allow changing the keys here (a read-only disk, a key given in the variable itself), or this pair is already the one in use',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'The disk of this server does not allow changing the keys here: change them on the server and deploy again',
                            ),
                        ),
                        429 => new Response(
                            description: 'Too Many Requests — too many wrong passwords (the same count as the login)',
                            content: new ErrorResponseSchema(
                                type: 'business_logic_error',
                                message: 'Too many wrong passwords: wait a few minutes and try again',
                            ),
                        ),
                    ],
                    summary: 'Generate a new JWT key pair',
                    description: 'Replaces the key pair with a new RSA one of 4096 bits. The previous pair goes to var/backups/jwt. The access tokens already issued stop working at once; the sessions stay, and the refresh token gets a new access token. Asks for the password of the owner. The audit log records the change. ROLE_OWNER.',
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
                input: GenerateJwtKeyPairRequest::class,
                output: GenerateJwtKeyPairOutput::class,
                errors: [],
                name: 'post_owner_jwt_keys_generate',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class GenerateJwtKeyPairEntryPoint {
}
