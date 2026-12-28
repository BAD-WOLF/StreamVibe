<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\Port;

use App\Application\KeyPair\DTO\Shared\Response\Model\VaultKeyPairSummary;
use App\Application\KeyPair\Shared\VaultKeyPair;
use SensitiveParameter;

/**
 * O par de chaves do cofre do Symfony (config/secrets) do ambiente que está
 * rodando.
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
interface VaultKeyPairStoreInterface
{
    /**
     * @return \App\Application\KeyPair\DTO\Shared\Response\Model\VaultKeyPairSummary
     */
    public function summary(): VaultKeyPairSummary;

    /**
     * Um par novo, ainda não gravado.
     *
     * @return \App\Application\KeyPair\Shared\VaultKeyPair
     */
    public function generate(): VaultKeyPair;

    /**
     * Confere um par enviado, ainda sem gravar: as duas chaves têm o formato
     * do cofre e uma é o par da outra.
     *
     * @param string $privateKey
     * @param string $publicKey
     *
     * @return \App\Application\KeyPair\Shared\VaultKeyPair
     *
     * @throws \App\Domain\Exception\UserValidationException
     */
    public function import(#[SensitiveParameter] string $privateKey, string $publicKey): VaultKeyPair;

    /**
     * Troca o par e cifra de novo os segredos que não abrem com ele, com cópia
     * dos arquivos em var/backups/secrets. Se a gravação ou o $onReplaced
     * falhar, tudo volta para o lugar.
     *
     * @param \App\Application\KeyPair\Shared\VaultKeyPair $keyPair
     * @param callable(): void $onReplaced roda com o par novo já no lugar
     *
     * @return void
     *
     * @throws \App\Domain\Exception\BusinessLogicException um segredo não abre com o par atual nem com o novo: ele se perderia (409)
     */
    public function replace(VaultKeyPair $keyPair, callable $onReplaced): void;
}
