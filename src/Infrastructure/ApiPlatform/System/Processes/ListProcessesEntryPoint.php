<?php

declare(strict_types = 1);

namespace App\Infrastructure\ApiPlatform\System\Processes;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\ParameterSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\ErrorResponseSchema;
use App\Infrastructure\ApiPlatform\Shared\OpenApi\Schema\UnauthorizedSchema;
use App\Infrastructure\ApiPlatform\System\Processes\Model\ListProcessesOutput;
use App\Infrastructure\Http\Controller\System\Processes\ListProcessesController;

/**
 * GET /{_locale}/api/system/processes — os processos do contêiner
 * (ROLE_DEV).
 *
 * Classe vazia de propósito: só declara a rota e a documentação. Quem
 * atende é o ListProcessesController, e o corpo de sucesso é o
 * ListProcessesOutput.
 *
 * NOTA (nov/2026): criado com o painel do sistema (ROLE_DEV).
 */
#[
    ApiResource(
        operations: [
            new Get(
                uriTemplate: '/system/processes',
                status: 200,
                controller: ListProcessesController::class,
                openapi: new Operation(
                    operationId: 'SystemListProcesses',
                    tags: ['System'],
                    responses: [
                        200 => new Response(
                            description: 'OK — the processes, by PID',
                        ),
                        401 => new Response(
                            description: 'Unauthorized — JWT missing, invalid or expired, or the account is blocked',
                            content: new UnauthorizedSchema(),
                        ),
                        403 => new Response(
                            description: 'Forbidden — the user of the JWT is not ROLE_DEV (http_error "Access Denied. The user doesn\'t have ROLE_DEV.")',
                            content: new ErrorResponseSchema(
                                type: 'http_error',
                                message: 'Access Denied. The user doesn\'t have ROLE_DEV.',
                            ),
                        ),
                    ],
                    summary: 'List the processes',
                    description: 'The processes the API sees, by PID: state, user, resident memory, CPU time, threads, start time, command line (secrets replaced by "***") and whether they belong to the container of the API. In Docker a container only sees its own processes; with pid: "host" (development) whole_machine is true and all the processes of the machine come. memory_total_bytes and cpu_total_seconds are those of the machine: the CPU usage of a process is how much its cpu_seconds grew between two readings, divided by how much cpu_total_seconds grew. ROLE_DEV.',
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
                output: ListProcessesOutput::class,
                errors: [],
                name: 'get_system_processes',
            ),
        ],
        formats: ['json' => ['application/json']],
    ),
]
final class ListProcessesEntryPoint
{
}
