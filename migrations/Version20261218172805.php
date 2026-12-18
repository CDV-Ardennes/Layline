<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The courses and the drafted documents of a conversation, and the documents each answer offers to download.
 */
final class Version20261218172805 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the courses and the drafted documents of the conversations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE drafted_document (id UUID NOT NULL, markdown TEXT NOT NULL, type VARCHAR(100) NOT NULL, event TEXT DEFAULT NULL, courses JSON NOT NULL, drafted_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, pending BOOLEAN NOT NULL, template VARCHAR(100) NOT NULL, conversation_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX drafted_document_template ON drafted_document (conversation_id, template)');
        $this->addSql('CREATE INDEX IDX_DEB675F79AC0396 ON drafted_document (conversation_id)');
        $this->addSql('ALTER TABLE drafted_document ADD CONSTRAINT FK_DEB675F79AC0396 FOREIGN KEY (conversation_id) REFERENCES conversation (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE chat_message ADD documents JSON DEFAULT \'[]\' NOT NULL');
        $this->addSql('ALTER TABLE conversation ADD courses JSON DEFAULT \'{}\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE drafted_document DROP CONSTRAINT FK_DEB675F79AC0396');
        $this->addSql('DROP TABLE drafted_document');
        $this->addSql('ALTER TABLE chat_message DROP documents');
        $this->addSql('ALTER TABLE conversation DROP courses');
    }
}
