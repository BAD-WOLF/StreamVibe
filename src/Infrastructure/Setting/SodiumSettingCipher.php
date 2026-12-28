<?php

declare(strict_types = 1);

namespace App\Infrastructure\Setting;

use App\Application\Setting\Port\SettingCipherInterface;
use LogicException;
use SodiumException;

/**
 * Implementação da SettingCipherInterface com o sodium (secretbox: XSalsa20
 * + Poly1305), com chaves derivadas do APP_SECRET (HKDF-SHA256, uma por
 * finalidade).
 *
 * - O valor cifrado é "v1:" + base64(nonce + texto cifrado); o "v1" deixa
 *   trocar o formato um dia sem perder os antigos.
 * - A impressão digital é um HMAC-SHA256 (12 caracteres hex), e não um hash
 *   puro: sem o APP_SECRET, não dá para testar senhas candidatas contra ela.
 * - Trocar o APP_SECRET faz os overrides cifrados deixarem de abrir
 *   (decrypt() = null): o painel avisa, e o owner grava de novo.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final readonly class SodiumSettingCipher implements SettingCipherInterface
{
    private const string PREFIX = 'v1:';

    private const int FINGERPRINT_LENGTH = 12;

    /**
     * @param string $appSecret %env(APP_SECRET)%
     */
    public function __construct(
        #[\SensitiveParameter]
        private string $appSecret,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function encrypt(#[\SensitiveParameter] string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox($value, $nonce, $this->key('encryption')));
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function decrypt(string $encrypted): ?string
    {
        if (!str_starts_with($encrypted, self::PREFIX)) {
            return null;
        }

        $raw = base64_decode(substr($encrypted, strlen(self::PREFIX)), true);

        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }

        try {
            $value = sodium_crypto_secretbox_open(
                substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                $this->key('encryption'),
            );
        } catch (SodiumException) {
            return null;
        }

        return $value === false ? null : $value;
    }

    /**
     * {@inheritDoc}
     */
    #[\Override]
    public function fingerprint(#[\SensitiveParameter] string $value): string
    {
        return substr(hash_hmac('sha256', $value, $this->key('fingerprint')), 0, self::FINGERPRINT_LENGTH);
    }

    /**
     * @param string $purpose
     *
     * @return string
     */
    private function key(string $purpose): string
    {
        if ($this->appSecret === '') {
            throw new LogicException('APP_SECRET is empty: the setting overrides cannot be encrypted');
        }

        return hash_hkdf('sha256', $this->appSecret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'streamvibe/setting-override/'.$purpose);
    }
}
