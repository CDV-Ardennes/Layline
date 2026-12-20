<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * « Partager »: the link that shows a snapshot of a conversation read-only, and the name of the users, shown on it.
 */
final class Version20261220163047 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the shares of the conversations, and the name of the users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE conversation_share (token VARCHAR(43) NOT NULL, shared_until TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, conversation_id UUID NOT NULL, PRIMARY KEY (token))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FBD0BE769AC0396 ON conversation_share (conversation_id)');
        $this->addSql('ALTER TABLE conversation_share ADD CONSTRAINT FK_FBD0BE769AC0396 FOREIGN KEY (conversation_id) REFERENCES conversation (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user ADD name VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation_share DROP CONSTRAINT FK_FBD0BE769AC0396');
        $this->addSql('DROP TABLE conversation_share');
        $this->addSql('ALTER TABLE app_user DROP name');
    }
}
