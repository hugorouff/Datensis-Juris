<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rattachement des fiches juridiques aux dossiers des sociétés, sans effacer les fiches historiques.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!($this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform), 'Migration prévue pour PostgreSQL.');
        $this->addSql('ALTER TABLE fiche ADD COLUMN dossier_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_FICHE_DOSSIER ON fiche (dossier_id)');
        $this->addSql('ALTER TABLE fiche ADD CONSTRAINT FK_FICHE_DOSSIER FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'Retour automatique interdit : supprimer dossier_id ferait perdre les affectations. Restaurer une sauvegarde contrôlée.');
    }
}
