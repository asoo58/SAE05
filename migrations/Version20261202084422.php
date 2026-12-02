<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202084422 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE chauffeur ADD nom VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE chauffeur ADD prenom VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE chauffeur ADD id_employe INT DEFAULT NULL');
        $this->addSql('ALTER TABLE chauffeur ADD CONSTRAINT FK_5CA777B826997AC9 FOREIGN KEY (id_employe) REFERENCES employe (id_employe) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5CA777B826997AC9 ON chauffeur (id_employe)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA legacy');
        $this->addSql('ALTER TABLE chauffeur DROP CONSTRAINT FK_5CA777B826997AC9');
        $this->addSql('DROP INDEX UNIQ_5CA777B826997AC9');
        $this->addSql('ALTER TABLE chauffeur DROP nom');
        $this->addSql('ALTER TABLE chauffeur DROP prenom');
        $this->addSql('ALTER TABLE chauffeur DROP id_employe');
    }
}
