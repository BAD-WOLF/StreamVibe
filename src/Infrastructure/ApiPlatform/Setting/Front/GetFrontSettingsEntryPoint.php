<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\Setting\Front;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Setting\Front\Model\GetFrontSettingsOutput;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\Http\Controller\Setting\Front\GetFrontSettingsController;

/**
 * GET /{_locale}/api/settings/front — a configuração do front (pública).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o GetFrontSettingsController, e o corpo de sucesso é o
 * GetFrontSettingsOutput.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/settings/front',
                status: 200,
                controller: GetFrontSettingsController::class,
                openapi: new Operation(
                    operationId: 'GetFrontSettings',
                    tags: ['Settings'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the settings of the front',
                        ),
                    ],
                    summary: 'Get the settings of the front',
                    description: 'What the front reads when it opens, before the login: the address of the API (null = the one of the build; it may have {hostname}, the host of the page), the hosts the Vite dev server accepts (["*"] = any), the origins its Content-Security-Policy allows besides the API and where its errors are reported (the DSN of Sentry; null = nowhere). Each field is a FRONT_* setting: the override of the owner, or the environment. Public; no secrets. Not cached (Cache-Control: no-store).',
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
                output: GetFrontSettingsOutput::class,
                errors: [],
                name: 'get_front_settings',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class GetFrontSettingsEntryPoint {
}
