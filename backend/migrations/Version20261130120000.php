<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ressources pédagogiques: tables "ressource", "ressource_like" (LIKE is reserved) and "commentaire".
 *  - group deleted → its resources (and their likes/comments) deleted (CASCADE); files removed by the API
 *  - author deleted → resources/comments kept, shown as "Ancien membre" (SET NULL)
 *  - UNIQUE (etudiant_id, ressource_id): one like per student per resource
 */
final class Version20261130120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create ressource, ressource_like and commentaire tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ressource (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(150) NOT NULL, description LONGTEXT DEFAULT NULL, type VARCHAR(10) NOT NULL, url VARCHAR(2048) DEFAULT NULL, nom_fichier VARCHAR(255) DEFAULT NULL, chemin_fichier VARCHAR(255) DEFAULT NULL, mime_type VARCHAR(120) DEFAULT NULL, taille INT DEFAULT NULL, tags JSON NOT NULL, created_at DATETIME NOT NULL, groupe_id INT NOT NULL, auteur_id INT DEFAULT NULL, INDEX idx_ressource_groupe_id (groupe_id, id), INDEX IDX_939F45447A45358C (groupe_id), INDEX IDX_939F454460BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ressource_like (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, etudiant_id INT NOT NULL, ressource_id INT NOT NULL, UNIQUE INDEX uniq_like_etudiant_ressource (etudiant_id, ressource_id), INDEX IDX_5CDC403ADDEAB1A3 (etudiant_id), INDEX IDX_5CDC403AFC6CD52A (ressource_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE commentaire (id INT AUTO_INCREMENT NOT NULL, contenu LONGTEXT NOT NULL, created_at DATETIME NOT NULL, ressource_id INT NOT NULL, auteur_id INT DEFAULT NULL, INDEX IDX_67F068BCFC6CD52A (ressource_id), INDEX IDX_67F068BC60BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ressource ADD CONSTRAINT FK_939F45447A45358C FOREIGN KEY (groupe_id) REFERENCES groupe (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ressource ADD CONSTRAINT FK_939F454460BB6FE6 FOREIGN KEY (auteur_id) REFERENCES etudiant (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE ressource_like ADD CONSTRAINT FK_5CDC403ADDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ressource_like ADD CONSTRAINT FK_5CDC403AFC6CD52A FOREIGN KEY (ressource_id) REFERENCES ressource (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE commentaire ADD CONSTRAINT FK_67F068BCFC6CD52A FOREIGN KEY (ressource_id) REFERENCES ressource (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE commentaire ADD CONSTRAINT FK_67F068BC60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES etudiant (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commentaire DROP FOREIGN KEY FK_67F068BC60BB6FE6');
        $this->addSql('ALTER TABLE commentaire DROP FOREIGN KEY FK_67F068BCFC6CD52A');
        $this->addSql('ALTER TABLE ressource_like DROP FOREIGN KEY FK_5CDC403AFC6CD52A');
        $this->addSql('ALTER TABLE ressource_like DROP FOREIGN KEY FK_5CDC403ADDEAB1A3');
        $this->addSql('ALTER TABLE ressource DROP FOREIGN KEY FK_939F454460BB6FE6');
        $this->addSql('ALTER TABLE ressource DROP FOREIGN KEY FK_939F45447A45358C');
        $this->addSql('DROP TABLE commentaire');
        $this->addSql('DROP TABLE ressource_like');
        $this->addSql('DROP TABLE ressource');
    }
}
