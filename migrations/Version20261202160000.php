<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Active pg_trgm et ajoute les index de performance pour la recherche nationale de recettes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_recette_titre_trgm ON recette USING GIN (titre gin_trgm_ops)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_recette_national_saison ON recette (saison_culturale, id_structure_origine) WHERE partage_national = true');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_recette_produit_inverse ON recette_produit (id_produit, id_recette)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_recette_produit_inverse');
        $this->addSql('DROP INDEX IF EXISTS idx_recette_national_saison');
        $this->addSql('DROP INDEX IF EXISTS idx_recette_titre_trgm');
    }
}