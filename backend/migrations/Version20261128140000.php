<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The profile photo becomes mandatory (etudiant.photo NOT NULL).
 * Accounts created before this rule get a default avatar so the column can be made NOT NULL.
 */
final class Version20261128140000 extends AbstractMigration
{
    private const DEFAULT_AVATAR = '/images/default-avatar.svg';

    public function getDescription(): string
    {
        return 'Make etudiant.photo mandatory (default avatar for existing accounts without a photo)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE etudiant SET photo = ? WHERE photo IS NULL OR photo = \'\'', [self::DEFAULT_AVATAR]);
        $this->addSql('ALTER TABLE etudiant CHANGE photo photo VARCHAR(255) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etudiant CHANGE photo photo VARCHAR(255) DEFAULT NULL');
        $this->addSql('UPDATE etudiant SET photo = NULL WHERE photo = ?', [self::DEFAULT_AVATAR]);
    }
}
