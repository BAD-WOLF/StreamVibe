<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\KeyPair\Upload;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Application\KeyPair\DTO\Upload\Request\UploadVaultKeyPairRequest;
use App\Infrastructure\ApiPlatform\KeyPair\Upload\Model\UploadVaultKeyPairOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\Http\Controller\KeyPair\Upload\UploadVaultKeyPairController;

/**
 * POST /{_locale}/api/owner/vault-keys/upload (ROLE_OWNER).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o UploadVaultKeyPairController, e o corpo de sucesso é o
 * UploadVaultKeyPairOutput.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
#[
    ApiResource(
        operations: [
            new Post(
                uriTemplate: '/owner/vault-keys/upload',
                status: 200,
                controller: UploadVaultKeyPairController::class,
                openapi: new Operation(
                    operationId: 'OwnerUploadVaultKeyPair',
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
                            description: 'Conflict — the disk of the server does not allow changing the keys here (a read-only disk, a key given in SYMFONY_DECRYPTION_SECRET), this pair is already the one in use, or a secret of the vault opens with neither pair',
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
                    summary: 'Upload a vault key pair',
                    description: 'Checks and saves a key pair: the content of the *.decrypt.private.php and *.encrypt.public.php files of Symfony (read as text, never run), or the keys in base64. One must be the pair of the other. When it is another pair, the secrets are encrypted again with it; when it is the current public key, it only puts back the private one. The rest is the same as generating a pair. ROLE_OWNER.',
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
                input: UploadVaultKeyPairRequest::class,
                output: UploadVaultKeyPairOutput::class,
                errors: [],
                name: 'post_owner_vault_keys_upload',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class UploadVaultKeyPairEntryPoint
{
}
