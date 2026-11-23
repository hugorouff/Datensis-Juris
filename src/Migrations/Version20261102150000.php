<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261102150000 extends AbstractMigration
{
    public function getDescription(): string { return 'Préférences de dossier et numéro de révision des documents.'; }
    public function up(Schema $schema): void
    {
        foreach (['expert_comptable','client_cabinet','confidentiel'] as $colonne) { $this->addSql('ALTER TABLE dossier ADD COLUMN '.$colonne.' BOOLEAN DEFAULT NULL'); }
        $this->addSql('ALTER TABLE document ADD COLUMN version INT DEFAULT 1 NOT NULL');
    }
    public function down(Schema $schema): void
    {
        foreach (['expert_comptable','client_cabinet','confidentiel'] as $colonne) { $this->addSql('ALTER TABLE dossier DROP COLUMN '.$colonne); }
        $this->addSql('ALTER TABLE document DROP COLUMN version');
    }
}
