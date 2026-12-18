<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * « Mes feuilles »: the conversations listed by last activity, with a generated title.
 */
final class Version20261218185113 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the title and the date of the last message to the conversations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation ADD title VARCHAR(120) DEFAULT NULL');

        // the existing conversations: the date of their last message, else their creation
        $this->addSql('ALTER TABLE conversation ADD last_message_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('UPDATE conversation c SET last_message_at = COALESCE((SELECT MAX(m.created_at) FROM chat_message m WHERE m.conversation_id = c.id), c.created_at)');
        $this->addSql('ALTER TABLE conversation ALTER last_message_at SET NOT NULL');

        $this->addSql('CREATE INDEX conversation_owner_last_message_idx ON conversation (owner_id, last_message_at, id)');
        $this->addSql('CREATE INDEX chat_message_conversation_created_idx ON chat_message (conversation_id, created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX chat_message_conversation_created_idx');
        $this->addSql('DROP INDEX conversation_owner_last_message_idx');
        $this->addSql('ALTER TABLE conversation DROP last_message_at');
        $this->addSql('ALTER TABLE conversation DROP title');
    }
}
