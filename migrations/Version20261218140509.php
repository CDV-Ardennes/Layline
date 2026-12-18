<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The login with Coupée: a user is identified by the "sub" claim, and a conversation belongs to the user who started it.
 */
final class Version20261218140509 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Users identified by Coupée, conversations owned by their author';
    }

    public function up(Schema $schema): void
    {
        // The conversations before the login have no author, and the users before it have no "sub" (no one could log
        // in as them): both go. The messages of the conversations go with them (ON DELETE CASCADE).
        $this->addSql('DELETE FROM conversation');
        $this->addSql('DELETE FROM app_user');
        $this->addSql('ALTER TABLE app_user ADD subject VARCHAR(255) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9FBCE3E7A ON app_user (subject)');
        $this->addSql('ALTER TABLE conversation ADD owner_id UUID NOT NULL');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E97E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_8A8E26E97E3C61F9 ON conversation (owner_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_88BDF3E9FBCE3E7A');
        $this->addSql('ALTER TABLE app_user DROP subject');
        $this->addSql('ALTER TABLE conversation DROP CONSTRAINT FK_8A8E26E97E3C61F9');
        $this->addSql('DROP INDEX IDX_8A8E26E97E3C61F9');
        $this->addSql('ALTER TABLE conversation DROP owner_id');
    }
}
