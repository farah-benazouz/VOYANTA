<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209090311 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE avis (id INT AUTO_INCREMENT NOT NULL, note SMALLINT NOT NULL, commentaire LONGTEXT NOT NULL, created_at DATETIME NOT NULL, approuve TINYINT NOT NULL, voyageur_id INT NOT NULL, offre_voyage_id INT NOT NULL, UNIQUE INDEX UNIQ_AVIS_VOYAGEUR_OFFRE (voyageur_id, offre_voyage_id), INDEX IDX_8F91ABF062915402 (voyageur_id), INDEX IDX_8F91ABF034414D50 (offre_voyage_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE destination (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(255) NOT NULL, pays VARCHAR(255) NOT NULL, ville VARCHAR(100) NOT NULL, categorie VARCHAR(100) NOT NULL, localisation VARCHAR(255) DEFAULT NULL, description LONGTEXT DEFAULT NULL, note_moyenne DOUBLE PRECISION DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE favori (id INT AUTO_INCREMENT NOT NULL, date_ajout DATETIME NOT NULL, voyageur_id INT NOT NULL, offre_voyage_id INT NOT NULL, UNIQUE INDEX UNIQ_FAVORI_VOYAGEUR_OFFRE (voyageur_id, offre_voyage_id), INDEX IDX_EF85A2CC62915402 (voyageur_id), INDEX IDX_EF85A2CC34414D50 (offre_voyage_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE offre_voyage (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(255) NOT NULL, type VARCHAR(255) NOT NULL, statut VARCHAR(50) NOT NULL, description LONGTEXT NOT NULL, prix NUMERIC(10, 2) NOT NULL, date_depart DATE NOT NULL, date_retour DATE NOT NULL, disponibilite TINYINT NOT NULL, places_disponibles INT NOT NULL, destination_id INT NOT NULL, INDEX IDX_5817E97E816C6140 (destination_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE paiement (id INT AUTO_INCREMENT NOT NULL, montant NUMERIC(10, 2) NOT NULL, mode_paiement VARCHAR(255) NOT NULL, statut VARCHAR(255) NOT NULL, date_paiement DATETIME NOT NULL, reservation_id INT NOT NULL, UNIQUE INDEX UNIQ_B1DC7A1EB83297E7 (reservation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, date_reservation DATETIME NOT NULL, statut VARCHAR(255) NOT NULL, nombre_voyageurs INT NOT NULL, montant_total NUMERIC(10, 2) NOT NULL, offre_voyage_id INT NOT NULL, voyageur_id INT NOT NULL, INDEX IDX_42C8495534414D50 (offre_voyage_id), INDEX IDX_42C8495562915402 (voyageur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE utilisateur (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(255) NOT NULL, prenom VARCHAR(255) NOT NULL, email VARCHAR(180) NOT NULL, mot_de_passe VARCHAR(255) NOT NULL, telephone VARCHAR(20) DEFAULT NULL, photo_profil VARCHAR(255) DEFAULT NULL, role VARCHAR(255) NOT NULL, date_inscription DATETIME NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, type VARCHAR(20) NOT NULL, preferences LONGTEXT DEFAULT NULL, budget_max NUMERIC(10, 2) DEFAULT NULL, poste VARCHAR(100) DEFAULT NULL, UNIQUE INDEX UNIQ_UTILISATEUR_EMAIL (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE avis ADD CONSTRAINT FK_8F91ABF062915402 FOREIGN KEY (voyageur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE avis ADD CONSTRAINT FK_8F91ABF034414D50 FOREIGN KEY (offre_voyage_id) REFERENCES offre_voyage (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE favori ADD CONSTRAINT FK_EF85A2CC62915402 FOREIGN KEY (voyageur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE favori ADD CONSTRAINT FK_EF85A2CC34414D50 FOREIGN KEY (offre_voyage_id) REFERENCES offre_voyage (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE offre_voyage ADD CONSTRAINT FK_5817E97E816C6140 FOREIGN KEY (destination_id) REFERENCES destination (id)');
        $this->addSql('ALTER TABLE paiement ADD CONSTRAINT FK_B1DC7A1EB83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495534414D50 FOREIGN KEY (offre_voyage_id) REFERENCES offre_voyage (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495562915402 FOREIGN KEY (voyageur_id) REFERENCES utilisateur (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE avis DROP FOREIGN KEY FK_8F91ABF062915402');
        $this->addSql('ALTER TABLE avis DROP FOREIGN KEY FK_8F91ABF034414D50');
        $this->addSql('ALTER TABLE favori DROP FOREIGN KEY FK_EF85A2CC62915402');
        $this->addSql('ALTER TABLE favori DROP FOREIGN KEY FK_EF85A2CC34414D50');
        $this->addSql('ALTER TABLE offre_voyage DROP FOREIGN KEY FK_5817E97E816C6140');
        $this->addSql('ALTER TABLE paiement DROP FOREIGN KEY FK_B1DC7A1EB83297E7');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495534414D50');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495562915402');
        $this->addSql('DROP TABLE avis');
        $this->addSql('DROP TABLE destination');
        $this->addSql('DROP TABLE favori');
        $this->addSql('DROP TABLE offre_voyage');
        $this->addSql('DROP TABLE paiement');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE utilisateur');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
