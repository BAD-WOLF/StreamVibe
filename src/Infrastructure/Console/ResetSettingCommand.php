<?php

declare(strict_types = 1);

namespace App\Infrastructure\Console;

use App\Application\Setting\DTO\Reset\Request\ResetSettingRequest;
use App\Application\Setting\UseCase\Reset\ResetSettingUseCase;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ValidationException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Remove o override de uma configuração pelo console:
 *
 *     php bin/console app:setting:reset CORS_ALLOW_ORIGIN
 *
 * A saída quando um override tranca o painel do owner (um
 * CORS_ALLOW_ORIGIN que bloqueia o front, um FRONT_API_URL errado): volta a
 * valer o ambiente. Usa o mesmo ResetSettingUseCase da API; a remoção entra
 * no log de auditoria com actor null.
 *
 * O nome aceita minúsculas (cors_allow_origin).
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
#[
    AsCommand(
        name: 'app:setting:reset',
        description: 'Removes the override of a setting saved in the owner panel: the environment counts again.',
    ),
]
final class ResetSettingCommand extends Command
{
    /**
     * @param \App\Application\Setting\UseCase\Reset\ResetSettingUseCase $resetSettingUseCase
     */
    public function __construct(
        private readonly ResetSettingUseCase $resetSettingUseCase,
    ) {
        parent::__construct();
    }

    /**
     * @return void
     */
    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'Name of the environment variable (CORS_ALLOW_ORIGIN, FRONT_API_URL...)');
    }

    /**
     * @param \Symfony\Component\Console\Input\InputInterface   $input
     * @param \Symfony\Component\Console\Output\OutputInterface $output
     *
     * @return int
     */
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = strtoupper(trim($input->getArgument('name')));

        try {
            $this->resetSettingUseCase->execute(new ResetSettingRequest(name: $name, actorId: null));
        } catch (ValidationException $exception) {
            $io->error($exception->getErrors());

            return Command::FAILURE;
        } catch (DomainException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('%s: the override was removed; the environment counts again from the next request.', $name));

        return Command::SUCCESS;
    }
}
