<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * « Résumé de la feuille (PDF) »: the summary written for a conversation, and the last activity it covers.
 */
final class Version20261220140946 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the summary of the conversations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation ADD digest TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE conversation ADD digest_up_to TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation DROP digest');
        $this->addSql('ALTER TABLE conversation DROP digest_up_to');
    }
}
