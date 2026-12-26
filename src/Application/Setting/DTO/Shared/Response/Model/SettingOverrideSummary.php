<?php

declare(strict_types = 1);

namespace App\Application\Setting\DTO\Shared\Response\Model;

use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * O override de uma configuração (`override` do SettingSummary):
 *
 *     {"value": "debug", "fingerprint": null, "readable": true,
 *      "updated_at": "2026-12-24T12:00:00+00:00", "updated_by": "owner@example.com"}
 *
 * - value / fingerprint: como nas fontes (SettingSource) — num segredo, só
 *   a impressão digital (ou o DSN com a senha trocada por ***);
 * - readable: false quando o valor cifrado não abre mais (o APP_SECRET
 *   mudou). Aí ele é ignorado — vale o ambiente — até ser gravado de novo
 *   ou removido; value e fingerprint vêm null;
 * - updated_by: o email de quem gravou; null = pelo console.
 *
 * NOTA (dez/2026): criado com as configurações do owner.
 */
final class SettingOverrideSummary {
    /**
     * @param string|null        $value
     * @param string|null        $fingerprint
     * @param bool               $readable
     * @param \DateTimeImmutable $updatedAt
     * @param string|null        $updatedBy
     */
    public function __construct(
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
        public private(set) bool $readable {
            /**
             * @return bool
             */ get => $this->readable;
        },
        #[SerializedName('updated_at')]
        public private(set) DateTimeImmutable $updatedAt {
            /**
             * @return \DateTimeImmutable
             */ get => $this->updatedAt;
        },
        #[SerializedName('updated_by')]
        public private(set) ?string $updatedBy {
            /**
             * @return string|null
             */ get => $this->updatedBy;
        },
    ) {
    }
}
