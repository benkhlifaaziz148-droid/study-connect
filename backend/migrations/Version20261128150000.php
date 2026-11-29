<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sprint 2: etudiant.created_at ("Membre depuis …" on the profile).
 * Existing accounts get the migration date, then the column becomes NOT NULL.
 */
final class Version20261128150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add etudiant.created_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etudiant ADD created_at DATETIME DEFAULT NULL');
        $this->addSql('UPDATE etudiant SET created_at = NOW() WHERE created_at IS NULL');
        $this->addSql('ALTER TABLE etudiant CHANGE created_at created_at DATETIME NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etudiant DROP created_at');
    }
}
