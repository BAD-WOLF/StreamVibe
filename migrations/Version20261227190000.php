<?php

declare(strict_types = 1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sessões: quando cada uma foi aberta e, do último uso, o IP e o navegador.
 *
 * As que já estão abertas ficam com a data da última renovação (ou a de
 * agora) e sem o IP e o navegador, que aparecem na próxima renovação.
 *
 * NOTA (dez/2026): criada na revisão da fase 2. Os comandos são os que o
 * Doctrine gera para o mapeamento em
 * src/Infrastructure/Persistence/Doctrine/Mapping/Authentication
 * (doctrine:schema:validate fica em dia depois dela).
 */
final class Version20261227190000 extends AbstractMigration
{
    /**
     * @return string
     */
    public function getDescription(): string
    {
        return 'Sessions: when each one was opened, and the IP and browser of its last use';
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE refresh_tokens ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('UPDATE refresh_tokens SET created_at = COALESCE(rotated_at, NOW())');
        $this->addSql('ALTER TABLE refresh_tokens ALTER created_at SET NOT NULL');
        $this->addSql('ALTER TABLE refresh_tokens ADD ip VARCHAR(45) DEFAULT NULL');
        $this->addSql('ALTER TABLE refresh_tokens ADD user_agent VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_REFRESH_TOKENS_USERNAME ON refresh_tokens (username)');
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_REFRESH_TOKENS_USERNAME');
        $this->addSql('ALTER TABLE refresh_tokens DROP created_at');
        $this->addSql('ALTER TABLE refresh_tokens DROP ip');
        $this->addSql('ALTER TABLE refresh_tokens DROP user_agent');
    }
}
