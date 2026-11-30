<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Notifications (Sprint 7): table "notification" + column etudiant.notifications_coupees
 * (categories turned off by the student).
 *  - recipient deleted → their notifications deleted (CASCADE)
 *  - actor deleted → notification kept without actor (SET NULL)
 * Existing students get "[]" (every category on) before the column becomes NOT NULL.
 */
final class Version20261201100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create notification table and etudiant.notifications_coupees';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(30) NOT NULL, texte VARCHAR(255) NOT NULL, lien VARCHAR(255) NOT NULL, cle VARCHAR(100) DEFAULT NULL, compteur INT NOT NULL, lue_le DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, destinataire_id INT NOT NULL, acteur_id INT DEFAULT NULL, INDEX idx_notification_destinataire (destinataire_id, lue_le, id), INDEX idx_notification_cle (destinataire_id, cle), INDEX IDX_BF5476CAA4F84F6E (destinataire_id), INDEX IDX_BF5476CADA6F574A (acteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAA4F84F6E FOREIGN KEY (destinataire_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CADA6F574A FOREIGN KEY (acteur_id) REFERENCES etudiant (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE etudiant ADD notifications_coupees JSON DEFAULT NULL');
        $this->addSql("UPDATE etudiant SET notifications_coupees = '[]'");
        $this->addSql('ALTER TABLE etudiant MODIFY notifications_coupees JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CADA6F574A');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAA4F84F6E');
        $this->addSql('DROP TABLE notification');
        $this->addSql('ALTER TABLE etudiant DROP notifications_coupees');
    }
}
