<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Generate;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Application\KeyPair\DTO\Generate\Request\GenerateVaultKeyPairRequest;
use App\Infrastructure\ApiPlatform\KeyPair\Generate\Model\GenerateVaultKeyPairOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\KeyPair\Generate\GenerateVaultKeyPairController;

/**
 * POST /{_locale}/api/owner/vault-keys/generate (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o GenerateVaultKeyPairController, e o corpo de sucesso é o
 * GenerateVaultKeyPairOutput.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/owner/vault-keys/generate',
                status: 200,
                controller: GenerateVaultKeyPairController::class,
                openapi: new Operation(
                    operationId: 'OwnerGenerateVaultKeyPair',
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
                            description: 'Conflict — the disk of the server does not allow changing the keys here (a read-only disk, a key given in SYMFONY_DECRYPTION_SECRET), or a secret of the vault does not open with the current pair',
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
                    summary: 'Generate a new vault key pair',
                    description: 'Replaces the key pair and encrypts every secret of the vault again with the new one: their values stay the same. The previous files go to var/backups/secrets. Refused when a secret does not open with the current pair, because it would be lost. Asks for the password of the owner. The audit log records the change. ROLE_OWNER.',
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
                input: GenerateVaultKeyPairRequest::class,
                output: GenerateVaultKeyPairOutput::class,
                errors: [],
                name: 'post_owner_vault_keys_generate',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class GenerateVaultKeyPairEntryPoint {
}
