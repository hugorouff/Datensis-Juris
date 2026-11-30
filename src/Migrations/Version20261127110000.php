<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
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
        $platform = $this->connection->getDatabasePlatform();
        if ($platform instanceof SQLitePlatform) {
            // En local, le schéma a parfois déjà été synchronisé par schema:update.
            if (!$this->connection->createSchemaManager()->introspectTable('fiche')->hasColumn('dossier_id')) {
                $this->addSql('ALTER TABLE fiche ADD COLUMN dossier_id INTEGER DEFAULT NULL REFERENCES dossier(id) ON DELETE RESTRICT');
                $this->addSql('CREATE INDEX IDX_FICHE_DOSSIER ON fiche (dossier_id)');
            }
            return;
        }
        $this->abortIf(!($platform instanceof PostgreSQLPlatform), 'Migration prévue pour PostgreSQL ou SQLite.');
        $this->addSql('ALTER TABLE fiche ADD COLUMN dossier_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_FICHE_DOSSIER ON fiche (dossier_id)');
        $this->addSql('ALTER TABLE fiche ADD CONSTRAINT FK_FICHE_DOSSIER FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'Retour automatique interdit : supprimer dossier_id ferait perdre les affectations. Restaurer une sauvegarde contrôlée.');
    }
}
