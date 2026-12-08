<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207172751 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE creneau (id INT AUTO_INCREMENT NOT NULL, langue VARCHAR(2) NOT NULL, semestre VARCHAR(2) NOT NULL, debut DATETIME NOT NULL, professeur VARCHAR(100) DEFAULT NULL, etudiant_nom VARCHAR(100) DEFAULT NULL, etudiant_prenom VARCHAR(100) DEFAULT NULL, etudiant_filiere VARCHAR(50) DEFAULT NULL, etudiant_email VARCHAR(180) DEFAULT NULL, reserve_le DATETIME DEFAULT NULL, INDEX IDX_F9668B5F9357758E71688FBCE81B0679 (langue, semestre, debut), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE creneau');
    }
}
