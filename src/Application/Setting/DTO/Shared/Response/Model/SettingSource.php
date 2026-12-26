<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\Shared\Response\Model;

/**
 * Uma fonte do ambiente de uma configuração (`sources` do SettingSummary):
 *
 *     {"origin": ".env.dev", "value": "*", "fingerprint": null, "active": true}
 *     {"origin": "vault", "value": null, "fingerprint": "3f2a9c01b7de", "active": false}
 *     {"origin": ".env", "value": "smtp://mailer:***@mailpit:1025", "fingerprint": "8d41e0aa52c3", "active": true}
 *
 * - origin: "server" (variável de verdade do servidor ou do contêiner), o
 *   arquivo (".env.dev.local", ".env.dev", ".env.local", ".env",
 *   ".env.local.php"), "vault" (o cofre do Symfony) ou "default" (o padrão
 *   da configuração);
 * - value: o valor; num segredo, null — ou, num DSN, o endereço com o
 *   usuário/senha trocados por *** — e "" quando está vazio;
 * - fingerprint: só nos segredos com valor — a mesma para o mesmo valor
 *   nesta instalação (compara fontes sem mostrar o segredo);
 * - value e fingerprint null: a fonte tem a variável, mas não deu para
 *   ler (o cofre sem a chave de decifrar);
 * - active: a que vale no ambiente. O override do banco, quando existe,
 *   vale por cima dela.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingSource {
    /**
     * @param string      $origin
     * @param string|null $value
     * @param string|null $fingerprint
     * @param bool        $active
     */
    public function __construct(
        public private(set) string $origin {
            /**
             * @return string
             */ get => $this->origin;
        },
        public private(set) ?string $value {
            /**
             * @return string|null
             */ get => $this->value;
        },
        public private(set) ?string $fingerprint {
            /**
             * @return string|null
             */ get => $this->fingerprint;
        },
        public private(set) bool $active {
            /**
             * @return bool
             */ get => $this->active;
        },
    ) {
    }
}
