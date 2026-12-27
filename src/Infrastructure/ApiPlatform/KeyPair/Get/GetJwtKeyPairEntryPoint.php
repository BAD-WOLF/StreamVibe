<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Get;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\KeyPair\Get\Model\GetJwtKeyPairOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\KeyPair\Get\GetJwtKeyPairController;

/**
 * GET /{_locale}/api/owner/jwt-keys (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o GetJwtKeyPairController, e o corpo de sucesso é o
 * GetJwtKeyPairOutput.
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/owner/jwt-keys',
                status: 200,
                controller: GetJwtKeyPairController::class,
                openapi: new Operation(
                    operationId: 'OwnerGetJwtKeyPair',
                    tags: ['Key pairs'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the state of the key pair',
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
                    summary: 'Show the JWT key pair',
                    description: 'The key pair that signs the access tokens in the running environment: the SHA-256 fingerprint of the public key, the size, when it was saved, what is wrong with it ("missing", "locked", "invalid" or "mismatch"; null when it works) and whether the disk of the server allows changing it here. The keys never leave the server. ROLE_OWNER.',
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
                output: GetJwtKeyPairOutput::class,
                errors: [],
                name: 'get_owner_jwt_keys',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class GetJwtKeyPairEntryPoint {
}
