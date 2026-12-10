<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202144000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute saison_culturale, id_saison sur recette et la table de liaison recette_produit.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE recette ADD saison_culturale VARCHAR(20) DEFAULT 'toutes' NOT NULL");
        $this->addSql('ALTER TABLE recette ADD id_saison INT DEFAULT NULL');
        $this->addSql('ALTER TABLE recette ADD CONSTRAINT FK_RECETTE_SAISON FOREIGN KEY (id_saison) REFERENCES saison (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_RECETTE_SAISON ON recette (id_saison)');

        $this->addSql('CREATE TABLE recette_produit (id_recette INT NOT NULL, id_produit INT NOT NULL, PRIMARY KEY (id_recette, id_produit))');
        $this->addSql('CREATE INDEX IDX_RECETTE_PRODUIT_RECETTE ON recette_produit (id_recette)');
        $this->addSql('CREATE INDEX IDX_RECETTE_PRODUIT_PRODUIT ON recette_produit (id_produit)');
        $this->addSql('ALTER TABLE recette_produit ADD CONSTRAINT FK_RECETTE_PRODUIT_RECETTE FOREIGN KEY (id_recette) REFERENCES recette (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE recette_produit ADD CONSTRAINT FK_RECETTE_PRODUIT_PRODUIT FOREIGN KEY (id_produit) REFERENCES produit (id_produit) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE recette_produit');
        $this->addSql('ALTER TABLE recette DROP CONSTRAINT FK_RECETTE_SAISON');
        $this->addSql('DROP INDEX IDX_RECETTE_SAISON');
        $this->addSql('ALTER TABLE recette DROP id_saison');
        $this->addSql('ALTER TABLE recette DROP saison_culturale');
    }
}