<?php

declare(strict_types = 1);

namespace App\Domain\Setting\Entity;

use DateTimeImmutable;

/**
 * O valor que o owner gravou no banco para uma configuração
 * (SettingCatalog): vale por cima do .env, do cofre e das variáveis do
 * servidor, até ser removido.
 *
 * Um segredo fica cifrado (encrypted = true, com uma chave derivada do
 * APP_SECRET): quem lê o banco não lê o segredo. Se o APP_SECRET mudar, o
 * valor deixa de abrir e é ignorado — o painel avisa, e o owner grava de
 * novo ou remove.
 *
 * Quem gravou fica como id + email, sem chave estrangeira (como no log de
 * auditoria): o registro continua legível depois que a conta for excluída.
 * null = pelo console.
 *
 * NOTA (dez/2026): criado com as configurações do owner. Mapeamento em
 * src/Infrastructure/Persistence/Doctrine/Mapping/Setting/SettingOverride.orm.xml.
 */
final class SettingOverride
{
    /**
     * @param string             $name           o nome da variável de ambiente
     * @param string             $value          o valor (cifrado quando $encrypted)
     * @param bool               $encrypted
     * @param \DateTimeImmutable $updatedAt
     * @param int|null           $updatedById
     * @param string|null        $updatedByEmail
     */
    public function __construct(
        public private(set) string $name {
            get => $this->name;
        },
        public private(set) string $value {
            get => $this->value;
        },
        public private(set) bool $encrypted {
            get => $this->encrypted;
        },
        public private(set) DateTimeImmutable $updatedAt {
            get => $this->updatedAt;
        },
        public private(set) ?int $updatedById {
            get => $this->updatedById;
        },
        public private(set) ?string $updatedByEmail {
            get => $this->updatedByEmail;
        },
    ) {
    }

    /**
     * Um valor novo para a mesma configuração.
     *
     * @param string             $value
     * @param bool               $encrypted
     * @param \DateTimeImmutable $updatedAt
     * @param int|null           $updatedById
     * @param string|null        $updatedByEmail
     *
     * @return void
     */
    public function change(string $value, bool $encrypted, DateTimeImmutable $updatedAt, ?int $updatedById, ?string $updatedByEmail): void
    {
        $this->value = $value;
        $this->encrypted = $encrypted;
        $this->updatedAt = $updatedAt;
        $this->updatedById = $updatedById;
        $this->updatedByEmail = $updatedByEmail;
    }
}
