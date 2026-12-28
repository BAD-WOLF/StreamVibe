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

/**
 * O par de chaves do JWT nos arquivos de JWT_SECRET_KEY e JWT_PUBLIC_KEY,
 * os mesmos que o LexikJWTAuthenticationBundle lê a cada requisição.
 *
 * - A troca, com a cópia do par anterior em var/backups/jwt/<data>, é do
 *   KeyFiles.
 * - Uma chave enviada nunca é gravada como veio: o OpenSSL a lê e a escreve
 *   de novo, cifrada com a passphrase do ambiente.
 * - As variáveis também podem trazer a própria chave em vez do caminho; aí
 *   não há arquivo para trocar (writable = false).
 *
 * NOTA (dez/2026): criado com o par de chaves do JWT no painel do owner.
 */
final readonly class OpenSslJwtKeyPairStore implements JwtKeyPairStoreInterface
{
    private const int GENERATED_BITS = 4096;

    private const int MINIMUM_BITS = 2048;

    /** Como começa uma chave em texto (PEM). */
    private const string PEM_HEADER = '-----BEGIN';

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
    #[\Override]
    public function summary(): JwtKeyPairSummary
    {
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
            updatedAt: $modified === false ? null : (new DateTimeImmutable('@'.$modified))->format(DATE_ATOM),
            problem: $this->problem($private, $public, $details)?->value,
            writable: $this->writable(),
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function generate(): JwtKeyPair
    {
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
    #[\Override]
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
    #[\Override]
    public function replace(JwtKeyPair $keyPair, callable $onReplaced): void
    {
        $files = [
            $this->privateKey => ['content' => $keyPair->privateKey, 'mode' => 0600],
            $this->publicKey => ['content' => $keyPair->publicKey, 'mode' => 0644],
        ];

        KeyFiles::oneAtATime(
            $this->backupDirectory,
            fn() => KeyFiles::replace($files, $this->backupDirectory, $onReplaced),
        );
    }

    /**
     * @param string|null $private
     * @param string|null $public
     * @param array{bits: int, key: string}|null $publicDetails
     *
     * @return \App\Domain\KeyPair\ValueObject\KeyPairProblem|null
     */
    private function problem(#[SensitiveParameter] ?string $private, ?string $public, ?array $publicDetails): ?KeyPairProblem
    {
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
    private function writable(): bool
    {
        if (self::isPem($this->privateKey) || self::isPem($this->publicKey)) {
            return false;
        }

        return KeyFiles::writable([dirname($this->privateKey), dirname($this->publicKey), $this->backupDirectory]);
    }

    /**
     * @param \OpenSSLAsymmetricKey $key
     *
     * @return \App\Application\KeyPair\Shared\JwtKeyPair
     *
     * @psalm-suppress TypeDoesNotContainType o Psalm sabe que a função escreve um texto; o PHPStan não
     */
    private function pack(OpenSSLAsymmetricKey $key): JwtKeyPair
    {
        $exported = openssl_pkey_export($key, $privateKey, $this->passphrase === '' ? null : $this->passphrase, [
            'encrypt_key' => $this->passphrase !== '',
            'encrypt_key_cipher' => OPENSSL_CIPHER_AES_256_CBC,
        ]);
        $details = self::rsaDetails($key);

        if (!$exported || !is_string($privateKey) || $details === null) {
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
    private function rejected(string $field, string $message): UserValidationException
    {
        return UserValidationException::multipleValidationErrors([$field => $this->translator->trans($message)]);
    }

    /**
     * O PEM de uma variável: o do arquivo ou o dela mesma.
     *
     * @param string $value
     *
     * @return string|null
     */
    private static function read(#[SensitiveParameter] string $value): ?string
    {
        return self::isPem($value) ? $value : KeyFiles::read($value);
    }

    /**
     * @param string $value
     *
     * @return bool
     */
    private static function isPem(#[SensitiveParameter] string $value): bool
    {
        return str_contains($value, self::PEM_HEADER);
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
    private static function openPrivate(#[SensitiveParameter] string $pem, #[SensitiveParameter] string $passphrase): ?OpenSSLAsymmetricKey
    {
        $key = str_starts_with(ltrim($pem), self::PEM_HEADER) ? openssl_pkey_get_private(ltrim($pem), $passphrase) : false;
        self::clearErrors();

        return $key === false ? null : $key;
    }

    /**
     * @param string $pem
     *
     * @return \OpenSSLAsymmetricKey|null
     */
    private static function openPublic(string $pem): ?OpenSSLAsymmetricKey
    {
        $key = str_starts_with(ltrim($pem), self::PEM_HEADER) ? openssl_pkey_get_public(ltrim($pem)) : false;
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
    private static function rsaDetails(OpenSSLAsymmetricKey $key): ?array
    {
        $details = openssl_pkey_get_details($key);

        if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || !is_int($details['bits']) || !is_string($details['key'])) {
            return null;
        }

        return ['bits' => $details['bits'], 'key' => $details['key']];
    }

    /**
     * SHA-256 da chave pública (DER), em pares separados por ":" — o mesmo de
     * openssl pkey -pubin -in public.pem -outform DER | openssl sha256 -c
     *
     * @param string $publicPem
     *
     * @return string
     */
    private static function fingerprint(string $publicPem): string
    {
        $der = (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s+/', '', $publicPem), true);

        return implode(':', str_split(hash('sha256', $der), 2));
    }

    /**
     * @param string $action
     *
     * @return \RuntimeException
     */
    private static function openSslFailure(string $action): RuntimeException
    {
        self::clearErrors();

        return new RuntimeException("OpenSSL could not {$action}");
    }

    /**
     * Esvazia a fila de erros do OpenSSL: senão ela reaparece no erro da
     * próxima operação (a do Lexik, por exemplo).
     *
     * @return void
     */
    private static function clearErrors(): void
    {
        while (openssl_error_string() !== false) {
            // cada chamada tira um erro da fila
        }
    }
}
