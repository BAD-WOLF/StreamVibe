<?php

declare(strict_types = 1);

namespace App\Application\KeyPair\Port;

use App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary;
use App\Application\KeyPair\Shared\JwtKeyPair;
use SensitiveParameter;

/**
 * O par de chaves do JWT do ambiente que está rodando (JWT_SECRET_KEY e
 * JWT_PUBLIC_KEY).
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
interface JwtKeyPairStoreInterface
{
    /**
     * @return \App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary
     */
    public function summary(): JwtKeyPairSummary;

    /**
     * Um par RSA novo, ainda não gravado.
     *
     * @return \App\Application\KeyPair\Shared\JwtKeyPair
     */
    public function generate(): JwtKeyPair;

    /**
     * Confere um par enviado, ainda sem gravar: a privada abre, as duas são
     * RSA de 2048 bits ou mais e uma é o par da outra. A privada volta
     * cifrada com a JWT_PASSPHRASE do ambiente.
     *
     * @param string      $privateKey
     * @param string      $publicKey
     * @param string|null $passphrase null = a JWT_PASSPHRASE do ambiente
     *
     * @return \App\Application\KeyPair\Shared\JwtKeyPair
     *
     * @throws \App\Domain\Exception\UserValidationException
     */
    public function import(
        #[SensitiveParameter] string $privateKey,
        string $publicKey,
        #[SensitiveParameter] ?string $passphrase,
    ): JwtKeyPair;

    /**
     * Troca o par, com cópia do anterior em var/backups/jwt. Se a gravação ou
     * o $onReplaced falhar, o par anterior volta para o lugar.
     *
     * @param \App\Application\KeyPair\Shared\JwtKeyPair $keyPair
     * @param callable(): void $onReplaced roda com o par novo já no lugar
     *
     * @return void
     */
    public function replace(JwtKeyPair $keyPair, callable $onReplaced): void;
}
