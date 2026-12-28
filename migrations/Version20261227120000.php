<?php

declare(strict_types = 1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sessões: cada linha de refresh_tokens passa a ser uma sessão, com o código
 * dela (na coluna refresh_token) e o número e a hora da última troca de
 * token.
 *
 * As linhas antigas guardavam o próprio token e não têm como virar sessão:
 * saem, e quem estava logado entra de novo uma vez.
 *
 * NOTA (dez/2026): criada com o RotatingRefreshTokenManager. O comando é o
 * que o Doctrine gera para o mapeamento em
 * src/Infrastructure/Persistence/Doctrine/Mapping/Authentication
 * (doctrine:schema:validate fica em dia depois dela).
 */
final class Version20261227120000 extends AbstractMigration
{
    /**
     * @return string
     */
    public function getDescription(): string
    {
        return 'Sessions: refresh_tokens keeps the session code and the rotation, not the token';
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM refresh_tokens');
        $this->addSql('ALTER TABLE refresh_tokens ADD generation INT DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE refresh_tokens ADD rotated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM refresh_tokens');
        $this->addSql('ALTER TABLE refresh_tokens DROP generation');
        $this->addSql('ALTER TABLE refresh_tokens DROP rotated_at');
    }
}
