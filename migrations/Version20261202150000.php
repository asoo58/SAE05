<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la colonne photo_url sur la table recette.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE recette ADD COLUMN IF NOT EXISTS photo_url VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE recette DROP COLUMN IF EXISTS photo_url');
    }
}