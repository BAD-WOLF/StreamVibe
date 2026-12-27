<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Upload;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Application\KeyPair\DTO\Upload\Request\UploadJwtKeyPairRequest;
use App\Infrastructure\ApiPlatform\KeyPair\Upload\Model\UploadJwtKeyPairOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\KeyPair\Upload\UploadJwtKeyPairController;

/**
 * POST /{_locale}/api/owner/jwt-keys/upload (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o UploadJwtKeyPairController, e o corpo de sucesso é o
 * UploadJwtKeyPairOutput.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/owner/jwt-keys/upload',
                status: 200,
                controller: UploadJwtKeyPairController::class,
                openapi: new Operation(
                    operationId: 'OwnerUploadJwtKeyPair',
                    tags: ['Key pairs'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the uploaded key pair is in use',
                        ),
                        400 => new Response(
                            description: 'Bad Request — "password" missing or wrong, or keys that do not work together',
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
                    summary: 'Upload a JWT key pair',
                    description: 'Checks and saves a key pair in PEM format: the private key must open (with "passphrase", or with the JWT_PASSPHRASE of the environment when it is null), both must be RSA of 2048 bits or more, and one must be the pair of the other. The private key is saved encrypted with the JWT_PASSPHRASE of the environment. The rest is the same as generating a pair. ROLE_OWNER.',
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
                input: UploadJwtKeyPairRequest::class,
                output: UploadJwtKeyPairOutput::class,
                errors: [],
                name: 'post_owner_jwt_keys_upload',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class UploadJwtKeyPairEntryPoint {
}
