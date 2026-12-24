<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261224132844 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Diagramme corrigé : avis lié à une réservation, paiement couvrant plusieurs réservations, images, enums catégorie et statut d\'offre';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE avis DROP FOREIGN KEY `FK_8F91ABF034414D50`');
        $this->addSql('ALTER TABLE avis DROP FOREIGN KEY `FK_8F91ABF062915402`');
        $this->addSql('DROP INDEX IDX_8F91ABF034414D50 ON avis');
        $this->addSql('DROP INDEX IDX_8F91ABF062915402 ON avis');
        $this->addSql('DROP INDEX UNIQ_AVIS_VOYAGEUR_OFFRE ON avis');
        $this->addSql('ALTER TABLE avis ADD reservation_id INT NOT NULL, DROP voyageur_id, DROP offre_voyage_id');
        $this->addSql('ALTER TABLE avis ADD CONSTRAINT FK_8F91ABF0B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8F91ABF0B83297E7 ON avis (reservation_id)');
        $this->addSql('ALTER TABLE destination ADD images LONGTEXT DEFAULT NULL, CHANGE categorie categorie VARCHAR(20) NOT NULL');
        $this->addSql('ALTER TABLE offre_voyage ADD image VARCHAR(255) DEFAULT NULL, CHANGE statut statut VARCHAR(20) NOT NULL');
        $this->addSql('ALTER TABLE paiement DROP FOREIGN KEY `FK_B1DC7A1EB83297E7`');
        $this->addSql('DROP INDEX UNIQ_B1DC7A1EB83297E7 ON paiement');
        $this->addSql('ALTER TABLE paiement DROP reservation_id, CHANGE date_paiement date_paiement DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE reservation ADD paiement_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849552A4C4478 FOREIGN KEY (paiement_id) REFERENCES paiement (id)');
        $this->addSql('CREATE INDEX IDX_42C849552A4C4478 ON reservation (paiement_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE avis DROP FOREIGN KEY FK_8F91ABF0B83297E7');
        $this->addSql('DROP INDEX UNIQ_8F91ABF0B83297E7 ON avis');
        $this->addSql('ALTER TABLE avis ADD offre_voyage_id INT NOT NULL, CHANGE reservation_id voyageur_id INT NOT NULL');
        $this->addSql('ALTER TABLE avis ADD CONSTRAINT `FK_8F91ABF034414D50` FOREIGN KEY (offre_voyage_id) REFERENCES offre_voyage (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE avis ADD CONSTRAINT `FK_8F91ABF062915402` FOREIGN KEY (voyageur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_8F91ABF034414D50 ON avis (offre_voyage_id)');
        $this->addSql('CREATE INDEX IDX_8F91ABF062915402 ON avis (voyageur_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_AVIS_VOYAGEUR_OFFRE ON avis (voyageur_id, offre_voyage_id)');
        $this->addSql('ALTER TABLE destination DROP images, CHANGE categorie categorie VARCHAR(100) NOT NULL');
        $this->addSql('ALTER TABLE offre_voyage DROP image, CHANGE statut statut VARCHAR(50) NOT NULL');
        $this->addSql('ALTER TABLE paiement ADD reservation_id INT NOT NULL, CHANGE date_paiement date_paiement DATETIME NOT NULL');
        $this->addSql('ALTER TABLE paiement ADD CONSTRAINT `FK_B1DC7A1EB83297E7` FOREIGN KEY (reservation_id) REFERENCES reservation (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B1DC7A1EB83297E7 ON paiement (reservation_id)');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849552A4C4478');
        $this->addSql('DROP INDEX IDX_42C849552A4C4478 ON reservation');
        $this->addSql('ALTER TABLE reservation DROP paiement_id');
    }
}
