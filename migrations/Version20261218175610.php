<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The question cards the answers ask, and the answers to them.
 */
final class Version20261218175610 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the question cards and their answers to the chat messages';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_message ADD questions JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE chat_message ADD answers JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_message DROP questions');
        $this->addSql('ALTER TABLE chat_message DROP answers');
    }
}
