<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sprint 3 – Groupes de travail: tables "groupe" and "membership".
 *  - membership has a UNIQUE (etudiant_id, groupe_id): a student cannot join the same group twice.
 *  - deleting a group or a student deletes their memberships (ON DELETE CASCADE).
 *  - deleting the creator keeps the group (createur_id → NULL).
 */
final class Version20261128160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create groupe and membership tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE groupe (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, filiere VARCHAR(20) DEFAULT NULL, quota SMALLINT NOT NULL, tags JSON NOT NULL, created_at DATETIME NOT NULL, createur_id INT DEFAULT NULL, INDEX idx_groupe_filiere (filiere), INDEX IDX_4B98C2173A201E5 (createur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE membership (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(10) NOT NULL, joined_at DATETIME NOT NULL, etudiant_id INT NOT NULL, groupe_id INT NOT NULL, UNIQUE INDEX uniq_membership_etudiant_groupe (etudiant_id, groupe_id), INDEX IDX_86FFD285DDEAB1A3 (etudiant_id), INDEX IDX_86FFD2857A45358C (groupe_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE groupe ADD CONSTRAINT FK_4B98C2173A201E5 FOREIGN KEY (createur_id) REFERENCES etudiant (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE membership ADD CONSTRAINT FK_86FFD285DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE membership ADD CONSTRAINT FK_86FFD2857A45358C FOREIGN KEY (groupe_id) REFERENCES groupe (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE membership DROP FOREIGN KEY FK_86FFD2857A45358C');
        $this->addSql('ALTER TABLE membership DROP FOREIGN KEY FK_86FFD285DDEAB1A3');
        $this->addSql('ALTER TABLE groupe DROP FOREIGN KEY FK_4B98C2173A201E5');
        $this->addSql('DROP TABLE membership');
        $this->addSql('DROP TABLE groupe');
    }
}
