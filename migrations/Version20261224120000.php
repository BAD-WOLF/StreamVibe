<?php

declare(strict_types = 1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Configurações do owner: a tabela setting_override, com o valor que o
 * owner grava no painel para uma variável de ambiente (vale por cima do
 * .env, do vault e das variáveis do servidor). Os segredos ficam cifrados.
 *
 * NOTA (dez/2026): criada com as configurações do owner. O comando é o que
 * o Doctrine gera para o mapeamento em
 * src/Infrastructure/Persistence/Doctrine/Mapping/Setting
 * (doctrine:schema:validate fica em dia depois dela).
 */
final class Version20261224120000 extends AbstractMigration
{
    /**
     * @return string
     */
    public function getDescription(): string
    {
        return 'Owner settings: setting_override table';
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE setting_override (value TEXT NOT NULL, encrypted BOOLEAN NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_by_id INT DEFAULT NULL, updated_by_email VARCHAR(180) DEFAULT NULL, name VARCHAR(64) NOT NULL, PRIMARY KEY (name))');
    }

    /**
     * @param \Doctrine\DBAL\Schema\Schema $schema
     *
     * @return void
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE setting_override');
    }
}
