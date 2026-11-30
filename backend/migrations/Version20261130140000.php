<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Événements (Sprint 6): tables "evenement", "participation" and "google_calendar_link".
 *  - group deleted → its events (and registrations) deleted (CASCADE); Google Agenda cleaned by the API first
 *  - organizer deleted → event kept, "Ancien membre" (SET NULL)
 *  - UNIQUE (etudiant_id, evenement_id): one registration per student per event
 *  - google_calendar_link: one per student (UNIQUE), tokens stored encrypted
 */
final class Version20261130140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create evenement, participation and google_calendar_link tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE evenement (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(150) NOT NULL, description LONGTEXT DEFAULT NULL, type VARCHAR(12) NOT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, lieu VARCHAR(150) DEFAULT NULL, lien_visio VARCHAR(2048) DEFAULT NULL, capacite INT DEFAULT NULL, created_at DATETIME NOT NULL, groupe_id INT DEFAULT NULL, createur_id INT DEFAULT NULL, INDEX idx_evenement_debut (debut), INDEX IDX_B26681E7A45358C (groupe_id), INDEX IDX_B26681E73A201E5 (createur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE google_calendar_link (id INT AUTO_INCREMENT NOT NULL, google_email VARCHAR(180) DEFAULT NULL, refresh_token LONGTEXT NOT NULL, access_token LONGTEXT DEFAULT NULL, access_token_expires_at DATETIME DEFAULT NULL, calendar_id VARCHAR(255) DEFAULT NULL, connected_at DATETIME NOT NULL, etudiant_id INT NOT NULL, UNIQUE INDEX UNIQ_5E4E00E7DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE participation (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, google_synced_at DATETIME DEFAULT NULL, etudiant_id INT NOT NULL, evenement_id INT NOT NULL, UNIQUE INDEX uniq_participation_etudiant_evenement (etudiant_id, evenement_id), INDEX IDX_AB55E24FDDEAB1A3 (etudiant_id), INDEX IDX_AB55E24FFD02F13 (evenement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE evenement ADD CONSTRAINT FK_B26681E7A45358C FOREIGN KEY (groupe_id) REFERENCES groupe (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE evenement ADD CONSTRAINT FK_B26681E73A201E5 FOREIGN KEY (createur_id) REFERENCES etudiant (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE google_calendar_link ADD CONSTRAINT FK_5E4E00E7DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE participation ADD CONSTRAINT FK_AB55E24FDDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE participation ADD CONSTRAINT FK_AB55E24FFD02F13 FOREIGN KEY (evenement_id) REFERENCES evenement (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE participation DROP FOREIGN KEY FK_AB55E24FFD02F13');
        $this->addSql('ALTER TABLE participation DROP FOREIGN KEY FK_AB55E24FDDEAB1A3');
        $this->addSql('ALTER TABLE google_calendar_link DROP FOREIGN KEY FK_5E4E00E7DDEAB1A3');
        $this->addSql('ALTER TABLE evenement DROP FOREIGN KEY FK_B26681E73A201E5');
        $this->addSql('ALTER TABLE evenement DROP FOREIGN KEY FK_B26681E7A45358C');
        $this->addSql('DROP TABLE participation');
        $this->addSql('DROP TABLE google_calendar_link');
        $this->addSql('DROP TABLE evenement');
    }
}
