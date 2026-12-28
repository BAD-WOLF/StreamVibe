<?php

declare(strict_types = 1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Log de auditoria: índice de quem fez, para achar o que uma conta fez como
 * já se acha o que foi feito nela.
 *
 * NOTA (dez/2026): criada na revisão da fase 2. O comando é o que o Doctrine
 * gera para o mapeamento em
 * src/Infrastructure/Persistence/Doctrine/Mapping/Audit
 * (doctrine:schema:validate fica em dia depois dela).
 */
final class Version20261227200000 extends AbstractMigration
{
    /**
     * @return string
     */
    public function getDescription(): string
    {
        return 'Audit log: index of who did it';
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IDX_AUDIT_LOG_ACTOR ON audit_log (actor_id)');
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_AUDIT_LOG_ACTOR');
    }
}
