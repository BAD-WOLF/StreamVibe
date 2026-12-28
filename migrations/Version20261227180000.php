<?php

declare(strict_types = 1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * O email das contas em minúsculas (User::normalizeEmail()).
 *
 * Duas contas com o mesmo email em maiúsculas diferentes: fica com ele a que
 * já está em minúsculas, ou a mais antiga. A outra continua no banco como
 * está, sem poder entrar, e o admin a vê (e a exclui) na lista de contas.
 *
 * NOTA (dez/2026): criada na revisão da fase 2.
 */
final class Version20261227180000 extends AbstractMigration
{
    /**
     * @return string
     */
    public function getDescription(): string
    {
        return 'Accounts: the email in lower case';
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE "user"
            SET email = LOWER(TRIM(email))
            WHERE email <> LOWER(TRIM(email))
              AND NOT EXISTS (
                  SELECT 1
                  FROM "user" same
                  WHERE same.id <> "user".id
                    AND LOWER(TRIM(same.email)) = LOWER(TRIM("user".email))
                    AND (same.email = LOWER(TRIM(same.email)) OR same.id < "user".id)
              )
            SQL);
        $this->addSql('UPDATE refresh_tokens SET username = LOWER(TRIM(username)) WHERE username <> LOWER(TRIM(username))');
    }

    /**
     * Não há o que desfazer: o jeito como cada email estava escrito não foi
     * guardado.
     *
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function down(Schema $schema): void
    {
    }
}
