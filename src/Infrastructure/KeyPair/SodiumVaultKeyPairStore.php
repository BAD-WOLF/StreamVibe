<?php

declare(strict_types = 1);

namespace App\Infrastructure\KeyPair;

use App\Application\KeyPair\DTO\Shared\Response\Model\VaultKeyPairSummary;
use App\Application\KeyPair\Port\VaultKeyPairStoreInterface;
use App\Application\KeyPair\Shared\VaultKeyPair;
use App\Domain\Exception\BusinessLogicException;
use App\Domain\Exception\UserValidationException;
use App\Domain\KeyPair\ValueObject\KeyPairProblem;
use DateTimeImmutable;
use SensitiveParameter;
use Stringable;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * O par de chaves do cofre nos arquivos de config/secrets/<ambiente>, os
 * mesmos do SodiumVault do Symfony (secrets:set, secrets:generate-keys).
 *
 * - <ambiente>.encrypt.public.php cifra e <ambiente>.decrypt.private.php
 *   abre; cada segredo é um arquivo <ambiente>.NOME.<hash>.php.
 * - Trocar o par sem cifrar os segredos de novo os perderia. Aqui a troca é
 *   das chaves e dos segredos juntos: ou tudo, ou nada (KeyFiles).
 * - Um arquivo enviado é PHP, mas nunca é executado: só o texto da chave é
 *   lido dele, e o que vai para o disco é escrito de novo.
 * - Com SYMFONY_DECRYPTION_SECRET (produção), a chave privada vem da
 *   variável: trocar o arquivo não adiantaria (writable = false).
 *
 * NOTA (dez/2026): criado com o par de chaves do cofre no painel do owner.
 */
final readonly class SodiumVaultKeyPairStore implements VaultKeyPairStoreInterface
{
    /** O conteúdo de um arquivo do cofre: return "\x3F\xA1...", com letras e números como estão. */
    private const string EXPORTED = '/^<\?php\s+(?:\/\/[^\n]*+\n\s*+)*+return "((?:\\\\x[0-9A-Fa-f]{2}|[A-Za-z0-9_.~-]++)*+)";\s*$/D';

    /**
     * @param string $directory a pasta do cofre do ambiente
     * @param string $backupDirectory
     * @param \Symfony\Contracts\Translation\TranslatorInterface $translator
     * @param \Stringable|string|null $decryptionKey SYMFONY_DECRYPTION_SECRET, já sem o base64; vazia = a do arquivo
     */
    public function __construct(
        private string $directory,
        private string $backupDirectory,
        private TranslatorInterface $translator,
        #[SensitiveParameter]
        private Stringable|string|null $decryptionKey = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function summary(): VaultKeyPairSummary
    {
        clearstatcache();
        $public = $this->publicKey();
        $path = $this->path('encrypt.public');
        $modified = is_file($path) ? filemtime($path) : false;

        return new VaultKeyPairSummary(
            environment: basename($this->directory),
            fingerprint: $public === null ? null : self::fingerprint($public),
            secrets: count($this->secretPaths()),
            updatedAt: $modified === false ? null : (new DateTimeImmutable('@'.$modified))->format(DATE_ATOM),
            problem: $this->problem($public)?->value,
            writable: !$this->isInEnvironment() && KeyFiles::writable([$this->directory, $this->backupDirectory]),
        );
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function generate(): VaultKeyPair
    {
        return self::pack(sodium_crypto_box_keypair());
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function import(#[SensitiveParameter] string $privateKey, string $publicKey): VaultKeyPair
    {
        $private = self::uploaded($privateKey, SODIUM_CRYPTO_BOX_KEYPAIRBYTES)
            ?? throw $this->rejected('private_key', 'This is not the private key of a Symfony vault (*.decrypt.private.php)');
        $public = self::uploaded($publicKey, SODIUM_CRYPTO_BOX_PUBLICKEYBYTES)
            ?? throw $this->rejected('public_key', 'This is not the public key of a Symfony vault (*.encrypt.public.php)');

        if (!self::isPair($private, $public)) {
            throw $this->rejected('public_key', 'This public key is not the pair of the private key');
        }

        return self::pack($private);
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function replace(VaultKeyPair $keyPair, callable $onReplaced): void
    {
        // a leitura dos segredos também: eles são cifrados de novo com a chave que está valendo
        KeyFiles::oneAtATime(
            $this->backupDirectory,
            fn() => KeyFiles::replace($this->filesFor($keyPair), $this->backupDirectory, $onReplaced),
        );
    }

    /**
     * Os arquivos do cofre com este par: as duas chaves e cada segredo, com o mesmo
     * valor, cifrado para ele.
     *
     * @param \App\Application\KeyPair\Shared\VaultKeyPair $keyPair
     *
     * @return array<string, array{content: string, mode: int}>
     */
    private function filesFor(VaultKeyPair $keyPair): array
    {
        $files = [
            $this->path('decrypt.private') => ['content' => $this->export('decrypt.private', $keyPair->privateKey), 'mode' => 0600],
            $this->path('encrypt.public') => ['content' => $this->export('encrypt.public', $keyPair->publicKey), 'mode' => 0644],
        ];
        $current = $this->privateKey();

        foreach ($this->secretPaths() as $name => $path) {
            $sealed = self::parse(KeyFiles::read($path));

            // Já é deste par: a chave que faltava voltou para o lugar.
            if (self::open($sealed, $keyPair->privateKey) !== null) {
                continue;
            }

            $value = self::open($sealed, $current) ?? throw BusinessLogicException::vaultLocked(
                $this->translator->trans('A secret of this vault does not open with the current key and would be lost: upload the right pair first'),
            );
            $files[$path] = ['content' => $this->export($name, sodium_crypto_box_seal($value, $keyPair->publicKey)), 'mode' => 0644];
        }

        return $files;
    }

    /**
     * @param string|null $public
     *
     * @return \App\Domain\KeyPair\ValueObject\KeyPairProblem|null
     */
    private function problem(?string $public): ?KeyPairProblem
    {
        $private = $this->privateKey();

        if ($private === null || $public === null) {
            $exists = is_file($this->path('encrypt.public'))
                && (is_file($this->path('decrypt.private')) || $this->isInEnvironment());

            return $exists ? KeyPairProblem::Invalid : KeyPairProblem::Missing;
        }

        if (!self::isPair($private, $public)) {
            return KeyPairProblem::Mismatch;
        }

        foreach ($this->secretPaths() as $path) {
            if (self::open(self::parse(KeyFiles::read($path)), $private) === null) {
                return KeyPairProblem::Unreadable;
            }
        }

        return null;
    }

    /**
     * @return string|null
     */
    private function publicKey(): ?string
    {
        return self::sized(self::parse(KeyFiles::read($this->path('encrypt.public'))), SODIUM_CRYPTO_BOX_PUBLICKEYBYTES);
    }

    /**
     * A chave privada que o Symfony usaria: a da variável vem antes da do arquivo.
     *
     * @return string|null
     */
    private function privateKey(): ?string
    {
        try {
            $key = (string) $this->decryptionKey;
        } catch (Throwable) {
            // a variável não é base64, e o Symfony nem olharia o arquivo
            return null;
        }

        return self::sized($key !== '' ? $key : self::parse(KeyFiles::read($this->path('decrypt.private'))), SODIUM_CRYPTO_BOX_KEYPAIRBYTES);
    }

    /**
     * Com a chave na variável, trocar os arquivos não mudaria nada.
     *
     * @return bool
     */
    private function isInEnvironment(): bool
    {
        try {
            return (string) $this->decryptionKey !== '';
        } catch (Throwable) {
            // definida, mas não é base64
            return true;
        }
    }

    /**
     * Os segredos do cofre: o nome no arquivo (NOME.<hash>) => o caminho.
     *
     * @return array<string, string>
     */
    private function secretPaths(): array
    {
        $prefix = basename($this->directory).'.';
        $files = is_dir($this->directory) ? scandir($this->directory) : false;
        $paths = [];

        foreach ($files === false ? [] : $files as $file) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\w+\.[0-9a-f]{6})\.php$/D', $file, $match) === 1) {
                $paths[$match[1]] = $this->directory.'/'.$file;
            }
        }

        return $paths;
    }

    /**
     * @param string $name
     *
     * @return string
     */
    private function path(string $name): string
    {
        return $this->directory.'/'.basename($this->directory).'.'.$name.'.php';
    }

    /**
     * O arquivo como o SodiumVault o escreve.
     *
     * @param string $name
     * @param string $data
     *
     * @return string
     */
    private function export(string $name, #[SensitiveParameter] string $data): string
    {
        return sprintf(
            "<?php // %s.%s on %s\n\n%sreturn \"%s\";\n",
            basename($this->directory),
            $name,
            date('r'),
            $name === 'decrypt.private' ? '// SYMFONY_DECRYPTION_SECRET='.base64_encode($data)."\n" : '',
            str_replace('%', '\x', rawurlencode($data)),
        );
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
     * Os bytes de um arquivo do cofre, sem executá-lo; null = outro formato.
     *
     * @param string|null $php
     *
     * @return string|null
     */
    private static function parse(#[SensitiveParameter] ?string $php): ?string
    {
        if ($php === null || preg_match(self::EXPORTED, $php, $match) !== 1) {
            return null;
        }

        return rawurldecode(str_replace('\x', '%', $match[1]));
    }

    /**
     * Uma chave enviada: o arquivo do Symfony, ou a chave em base64 (o formato
     * da SYMFONY_DECRYPTION_SECRET).
     *
     * @param string $content
     * @param int $size
     *
     * @return string|null
     */
    private static function uploaded(#[SensitiveParameter] string $content, int $size): ?string
    {
        $content = trim($content);
        $base64 = base64_decode($content, true);

        return self::sized(self::parse($content) ?? ($base64 === false ? null : $base64), $size);
    }

    /**
     * @param string|null $key
     * @param int $size
     *
     * @return string|null
     */
    private static function sized(#[SensitiveParameter] ?string $key, int $size): ?string
    {
        return $key !== null && strlen($key) === $size ? $key : null;
    }

    /**
     * @param string|null $sealed
     * @param string|null $private
     *
     * @return string|null null = não abre com esta chave
     */
    private static function open(?string $sealed, #[SensitiveParameter] ?string $private): ?string
    {
        $value = $sealed === null || $private === null ? false : sodium_crypto_box_seal_open($sealed, $private);

        return $value === false ? null : $value;
    }

    /**
     * A privada do Sodium é a chave secreta seguida da pública. A pública é
     * calculada de novo: num arquivo mexido, as duas metades podem não combinar.
     *
     * @param string $private
     * @param string $public
     *
     * @return bool
     */
    private static function isPair(#[SensitiveParameter] string $private, string $public): bool
    {
        return hash_equals($public, sodium_crypto_box_publickey($private))
            && hash_equals($public, sodium_crypto_box_publickey_from_secretkey(sodium_crypto_box_secretkey($private)));
    }

    /**
     * @param string $private
     *
     * @return \App\Application\KeyPair\Shared\VaultKeyPair
     */
    private static function pack(#[SensitiveParameter] string $private): VaultKeyPair
    {
        $public = sodium_crypto_box_publickey($private);

        return new VaultKeyPair($private, $public, self::fingerprint($public));
    }

    /**
     * SHA-256 da chave pública, em pares separados por ":".
     *
     * @param string $public
     *
     * @return string
     */
    private static function fingerprint(string $public): string
    {
        return implode(':', str_split(hash('sha256', $public), 2));
    }
}
