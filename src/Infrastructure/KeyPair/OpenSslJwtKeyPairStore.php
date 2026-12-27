<?php

declare(strict_types = 1);

namespace App\Infrastructure\KeyPair;

use App\Application\KeyPair\DTO\Shared\Response\Model\JwtKeyPairSummary;
use App\Application\KeyPair\Port\JwtKeyPairStoreInterface;
use App\Application\KeyPair\Shared\JwtKeyPair;
use App\Domain\Exception\UserValidationException;
use App\Domain\KeyPair\ValueObject\KeyPairProblem;
use DateTimeImmutable;
use OpenSSLAsymmetricKey;
use RuntimeException;
use SensitiveParameter;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * O par de chaves do JWT nos arquivos de JWT_SECRET_KEY e JWT_PUBLIC_KEY,
 * os mesmos que o LexikJWTAuthenticationBundle lê a cada requisição.
 *
 * - Cada arquivo é trocado de uma vez (um temporário na mesma pasta e
 *   rename()): ninguém lê uma chave pela metade.
 * - O par anterior vai antes para var/backups/jwt/<data>, fora do git e da
 *   imagem, legível só por quem roda a API.
 * - Uma chave enviada nunca é gravada como veio: o OpenSSL a lê e a escreve
 *   de novo, cifrada com a passphrase do ambiente.
 * - As variáveis também podem trazer a própria chave em vez do caminho; aí
 *   não há arquivo para trocar (writable = false).
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class OpenSslJwtKeyPairStore implements JwtKeyPairStoreInterface {
    private const int GENERATED_BITS = 4096;

    private const int MINIMUM_BITS = 2048;

    /**
     * @param string $privateKey JWT_SECRET_KEY: o caminho do PEM (ou o PEM)
     * @param string $publicKey JWT_PUBLIC_KEY
     * @param string $passphrase JWT_PASSPHRASE
     * @param string $environment %kernel.environment%
     * @param string $backupDirectory
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     */
    public function __construct(
        #[SensitiveParameter]
        private string $privateKey,
        private string $publicKey,
        #[SensitiveParameter]
        private string $passphrase,
        private string $environment,
        private string $backupDirectory,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function summary(): JwtKeyPairSummary {
        clearstatcache();
        $private = self::read($this->privateKey);
        $public = self::read($this->publicKey);
        $publicKey = $public === null ? null : self::openPublic($public);
        $details = $publicKey === null ? null : self::rsaDetails($publicKey);
        $modified = is_file($this->privateKey) ? filemtime($this->privateKey) : false;

        return new JwtKeyPairSummary(
            environment: $this->environment,
            fingerprint: $details === null ? null : self::fingerprint($details['key']),
            bits: $details['bits'] ?? null,
            updatedAt: $modified === false ? null : (new DateTimeImmutable('@' . $modified))->format(DATE_ATOM),
            problem: $this->problem($private, $public, $details)?->value,
            writable: $this->writable(),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function generate(): JwtKeyPair {
        $key = openssl_pkey_new([
            'digest_alg' => 'sha256',
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => self::GENERATED_BITS,
        ]);

        if ($key === false) {
            throw self::openSslFailure('generate a key pair');
        }

        return $this->pack($key);
    }

    /**
     * {@inheritDoc}
     */
    public function import(
        #[SensitiveParameter] string $privateKey,
        string $publicKey,
        #[SensitiveParameter] ?string $passphrase,
    ): JwtKeyPair {
        $private = self::openPrivate($privateKey, $passphrase ?? $this->passphrase)
            ?? throw $this->rejected('private_key', 'This private key does not open: check the file and its passphrase');
        $public = self::openPublic($publicKey)
            ?? throw $this->rejected('public_key', 'This is not a public key in PEM format');
        $privateDetails = self::rsaDetails($private);

        if ($privateDetails === null || $privateDetails['bits'] < self::MINIMUM_BITS) {
            throw $this->rejected('private_key', 'Use an RSA key of 2048 bits or more');
        }

        if ($privateDetails['key'] !== (self::rsaDetails($public)['key'] ?? null)) {
            throw $this->rejected('public_key', 'This public key is not the pair of the private key');
        }

        return $this->pack($private);
    }

    /**
     * {@inheritDoc}
     */
    public function replace(JwtKeyPair $keyPair, callable $onReplaced): void {
        $previous = [
            $this->privateKey => self::read($this->privateKey),
            $this->publicKey => self::read($this->publicKey),
        ];
        $this->backup($previous);

        try {
            self::write($this->privateKey, $keyPair->privateKey, 0600);
            self::write($this->publicKey, $keyPair->publicKey, 0644);
            $onReplaced();
        } catch (Throwable $failure) {
            foreach ($previous as $path => $content) {
                if ($content === null) {
                    @unlink($path);
                } else {
                    self::write($path, $content, 0600);
                }
            }

            throw $failure;
        }
    }

    /**
     * @param string|null $private
     * @param string|null $public
     * @param array{bits: int, key: string}|null $publicDetails
     *
     * @return \App\Domain\KeyPair\ValueObject\KeyPairProblem|null
     */
    private function problem(#[SensitiveParameter] ?string $private, ?string $public, ?array $publicDetails): ?KeyPairProblem {
        if ($private === null || $public === null) {
            return KeyPairProblem::Missing;
        }

        $key = self::openPrivate($private, $this->passphrase);

        return match (true) {
            $key === null => KeyPairProblem::Locked,
            $publicDetails === null => KeyPairProblem::Invalid,
            (self::rsaDetails($key)['key'] ?? null) !== $publicDetails['key'] => KeyPairProblem::Mismatch,
            default => null,
        };
    }

    /**
     * Dá para trocar os dois arquivos e guardar a cópia?
     *
     * @return bool
     */
    private function writable(): bool {
        if (self::isPem($this->privateKey) || self::isPem($this->publicKey)) {
            return false;
        }

        foreach ([dirname($this->privateKey), dirname($this->publicKey), $this->backupDirectory] as $directory) {
            while (!is_dir($directory) && dirname($directory) !== $directory) {
                $directory = dirname($directory);
            }

            if (!is_writable($directory)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, string|null> $files caminho => conteúdo
     *
     * @return void
     */
    private function backup(#[SensitiveParameter] array $files): void {
        $files = array_filter($files, static fn(?string $content): bool => $content !== null);

        if ($files === []) {
            return;
        }

        $directory = $this->backupDirectory . '/' . (new DateTimeImmutable())->format('Ymd-His-u');
        self::makeDirectory($directory, 0700);

        foreach ($files as $path => $content) {
            self::write($directory . '/' . basename($path), $content, 0600);
        }
    }

    /**
     * @param \OpenSSLAsymmetricKey $key
     *
     * @return \App\Application\KeyPair\Shared\JwtKeyPair
     */
    private function pack(OpenSSLAsymmetricKey $key): JwtKeyPair {
        $exported = openssl_pkey_export($key, $privateKey, $this->passphrase === '' ? null : $this->passphrase, [
            'encrypt_key' => $this->passphrase !== '',
            'encrypt_key_cipher' => OPENSSL_CIPHER_AES_256_CBC,
        ]);
        $details = self::rsaDetails($key);

        if (!$exported || $details === null) {
            throw self::openSslFailure('export the key pair');
        }

        return new JwtKeyPair($privateKey, $details['key'], self::fingerprint($details['key']));
    }

    /**
     * @param string $field
     * @param string $message
     *
     * @return \App\Domain\Exception\UserValidationException
     */
    private function rejected(string $field, string $message): UserValidationException {
        return UserValidationException::multipleValidationErrors([$field => $this->translator->trans($message)]);
    }

    /**
     * O PEM de uma variável: o do arquivo ou o dela mesma.
     *
     * @param string $value
     *
     * @return string|null
     */
    private static function read(#[SensitiveParameter] string $value): ?string {
        if (self::isPem($value)) {
            return $value;
        }

        $content = is_file($value) && is_readable($value) ? file_get_contents($value) : false;

        return $content === false ? null : $content;
    }

    /**
     * @param string $value
     *
     * @return bool
     */
    private static function isPem(#[SensitiveParameter] string $value): bool {
        return str_contains($value, '-----BEGIN');
    }

    /**
     * Só um PEM: o OpenSSL também aceitaria "file://...", e um texto enviado
     * não pode fazer o servidor abrir um arquivo dele.
     *
     * @param string $pem
     * @param string $passphrase
     *
     * @return \OpenSSLAsymmetricKey|null
     */
    private static function openPrivate(#[SensitiveParameter] string $pem, #[SensitiveParameter] string $passphrase): ?OpenSSLAsymmetricKey {
        $key = str_starts_with(ltrim($pem), '-----BEGIN') ? openssl_pkey_get_private(ltrim($pem), $passphrase) : false;
        self::clearErrors();

        return $key === false ? null : $key;
    }

    /**
     * @param string $pem
     *
     * @return \OpenSSLAsymmetricKey|null
     */
    private static function openPublic(string $pem): ?OpenSSLAsymmetricKey {
        $key = str_starts_with(ltrim($pem), '-----BEGIN') ? openssl_pkey_get_public(ltrim($pem)) : false;
        self::clearErrors();

        return $key === false ? null : $key;
    }

    /**
     * O tamanho e a chave pública (PEM) de uma chave RSA; null = não é RSA.
     *
     * @param \OpenSSLAsymmetricKey $key
     *
     * @return array{bits: int, key: string}|null
     */
    private static function rsaDetails(OpenSSLAsymmetricKey $key): ?array {
        $details = openssl_pkey_get_details($key);

        return $details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA
            ? null
            : ['bits' => $details['bits'], 'key' => $details['key']];
    }

    /**
     * SHA-256 da chave pública (DER), em pares separados por ":" — o mesmo de
     * openssl pkey -pubin -in public.pem -outform DER | openssl sha256 -c
     *
     * @param string $publicPem
     *
     * @return string
     */
    private static function fingerprint(string $publicPem): string {
        $der = (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $publicPem), true);

        return implode(':', str_split(hash('sha256', $der), 2));
    }

    /**
     * Grava de uma vez, mantendo a permissão e o dono do arquivo que estava lá.
     *
     * @param string $path
     * @param string $content
     * @param int $mode para um arquivo novo
     *
     * @return void
     */
    private static function write(string $path, #[SensitiveParameter] string $content, int $mode): void {
        clearstatcache();
        $current = is_file($path) ? stat($path) : false;
        self::makeDirectory(dirname($path), 0755);
        $temporary = tempnam(dirname($path), '.key');

        if ($temporary === false || dirname($temporary) !== rtrim((string) realpath(dirname($path)), '/')) {
            if ($temporary !== false) {
                @unlink($temporary);
            }

            throw new RuntimeException('Could not write in the directory of the key files');
        }

        if ($current !== false) {
            @chown($temporary, $current['uid']);
            @chgrp($temporary, $current['gid']);
        }

        if (
            file_put_contents($temporary, $content) !== strlen($content)
            || !chmod($temporary, $current === false ? $mode : $current['mode'] & 0777)
            || !rename($temporary, $path)
        ) {
            @unlink($temporary);

            throw new RuntimeException('Could not write a key file');
        }
    }

    /**
     * @param string $directory
     * @param int $mode
     *
     * @return void
     */
    private static function makeDirectory(string $directory, int $mode): void {
        if (!is_dir($directory) && !@mkdir($directory, $mode, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the directory of the key files');
        }
    }

    /**
     * @param string $action
     *
     * @return \RuntimeException
     */
    private static function openSslFailure(string $action): RuntimeException {
        self::clearErrors();

        return new RuntimeException("OpenSSL could not {$action}");
    }

    /**
     * Esvazia a fila de erros do OpenSSL: senão ela reaparece no erro da
     * próxima operação (a do Lexik, por exemplo).
     *
     * @return void
     */
    private static function clearErrors(): void {
        while (openssl_error_string() !== false) {
        }
    }
}
