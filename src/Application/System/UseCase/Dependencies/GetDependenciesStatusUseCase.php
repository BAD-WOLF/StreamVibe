<?php

declare(strict_types = 1);

namespace App\Application\System\UseCase\Dependencies;

use App\Application\Shared\Port\SecretMaskerInterface;
use App\Application\System\DTO\Dependencies\Response\GetDependenciesStatusResponse;
use App\Application\System\Port\CacheServerProbeInterface;
use App\Application\System\Port\DatabaseInspectorInterface;
use App\Application\System\Port\MailServerProbeInterface;
use App\Application\System\Port\MovieDatabaseProbeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * As dependências da API, conferidas na hora (GET /system/dependencies,
 * ROLE_DEV): o banco de dados, o TMDB, o servidor de email e o Redis.
 *
 * As mensagens de erro vêm do driver do banco, do HttpClient, do Mailer e do
 * Redis, que podem citar endereços com usuário e senha: passam pelo
 * SecretMasker antes de sair.
 *
 * Não tem Request DTO: o endpoint não recebe nada.
 *
 * NOTA (nov/2026): criado com o painel do sistema (ROLE_DEV).
 *
 * NOTA (dez/2026): o servidor de email e o Redis.
 */
final readonly class GetDependenciesStatusUseCase
{
    /**
     * @param \App\Application\System\Port\DatabaseInspectorInterface  $database
     * @param \App\Application\System\Port\MovieDatabaseProbeInterface $movieDatabase
     * @param \App\Application\System\Port\MailServerProbeInterface    $mailServer
     * @param \App\Application\System\Port\CacheServerProbeInterface   $cacheServer
     * @param \App\Application\Shared\Port\SecretMaskerInterface       $secretMasker
     * @param \Symfony\Contracts\Translation\TranslatorInterface       $translator
     */
    public function __construct(
        private DatabaseInspectorInterface $database,
        private MovieDatabaseProbeInterface $movieDatabase,
        private MailServerProbeInterface $mailServer,
        private CacheServerProbeInterface $cacheServer,
        private SecretMaskerInterface $secretMasker,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return \App\Application\System\DTO\Dependencies\Response\GetDependenciesStatusResponse
     */
    public function execute(): GetDependenciesStatusResponse
    {
        $database = $this->database->inspect();
        $tmdb = $this->movieDatabase->probe();
        $mailer = $this->mailServer->probe();
        $redis = $this->cacheServer->probe();

        return GetDependenciesStatusResponse::success(
            database: $database->error === null ? $database : $database->withError($this->secretMasker->mask($database->error)),
            tmdb: $tmdb->error === null ? $tmdb : $tmdb->withError($this->secretMasker->mask($tmdb->error)),
            mailer: $mailer->error === null ? $mailer : $mailer->withError($this->secretMasker->mask($mailer->error)),
            redis: $redis->error === null ? $redis : $redis->withError($this->secretMasker->mask($redis->error)),
            message: $this->translator->trans('Dependencies checked successfully'),
        );
    }
}
