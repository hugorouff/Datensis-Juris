<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261027105854 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE acte (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, titre VARCHAR(255) NOT NULL, donnees CLOB NOT NULL, statut VARCHAR(20) NOT NULL, fichier VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, dossier_id INTEGER NOT NULL, modele_id INTEGER NOT NULL, created_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_9EC41326611C0C56 FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_9EC41326AC14B70A FOREIGN KEY (modele_id) REFERENCES acte_modele (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_9EC41326B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_9EC41326611C0C56 ON acte (dossier_id)');
        $this->addSql('CREATE INDEX IDX_9EC41326AC14B70A ON acte (modele_id)');
        $this->addSql('CREATE INDEX IDX_9EC41326B03A8386 ON acte (created_by_id)');
        $this->addSql('CREATE TABLE acte_modele (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(80) NOT NULL, titre VARCHAR(255) NOT NULL, description CLOB DEFAULT NULL, champs CLOB NOT NULL, contenu CLOB NOT NULL, actif BOOLEAN NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8114C6C477153098 ON acte_modele (code)');
        $this->addSql('CREATE TABLE app_user (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, nom VARCHAR(120) NOT NULL, roles CLOB NOT NULL, password VARCHAR(255) NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE TABLE dossier (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, raison_sociale VARCHAR(255) NOT NULL, forme_juridique VARCHAR(30) DEFAULT NULL, siren VARCHAR(9) DEFAULT NULL, capital NUMERIC(14, 2) DEFAULT NULL, adresse VARCHAR(255) DEFAULT NULL, code_postal VARCHAR(10) DEFAULT NULL, ville VARCHAR(100) DEFAULT NULL, representant_legal VARCHAR(150) DEFAULT NULL, date_cloture DATE DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)');
        $this->addSql('CREATE TABLE dossier_collaborateur (dossier_id INTEGER NOT NULL, user_id INTEGER NOT NULL, PRIMARY KEY (dossier_id, user_id), CONSTRAINT FK_6D4F2AD5611C0C56 FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_6D4F2AD5A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_6D4F2AD5611C0C56 ON dossier_collaborateur (dossier_id)');
        $this->addSql('CREATE INDEX IDX_6D4F2AD5A76ED395 ON dossier_collaborateur (user_id)');
        $this->addSql('CREATE TABLE mission (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, type VARCHAR(40) NOT NULL, titre VARCHAR(255) NOT NULL, statut VARCHAR(20) NOT NULL, echeance DATE DEFAULT NULL, notes CLOB DEFAULT NULL, created_at DATETIME NOT NULL, dossier_id INTEGER NOT NULL, CONSTRAINT FK_9067F23C611C0C56 FOREIGN KEY (dossier_id) REFERENCES dossier (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_9067F23C611C0C56 ON mission (dossier_id)');
        $this->addSql('CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, body CLOB NOT NULL, headers CLOB NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (queue_name, available_at, delivered_at, id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE acte');
        $this->addSql('DROP TABLE acte_modele');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE dossier');
        $this->addSql('DROP TABLE dossier_collaborateur');
        $this->addSql('DROP TABLE mission');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
