<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Administration: etudiant.roles (["ROLE_ADMIN"] for administrators) and etudiant.suspendu_le
 * (account suspended by an administrator). Existing accounts get "[]" (regular students).
 */
final class Version20261201120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add etudiant.roles and etudiant.suspendu_le';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etudiant ADD roles JSON DEFAULT NULL, ADD suspendu_le DATETIME DEFAULT NULL');
        $this->addSql("UPDATE etudiant SET roles = '[]'");
        $this->addSql('ALTER TABLE etudiant MODIFY roles JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etudiant DROP roles, DROP suspendu_le');
    }
}
