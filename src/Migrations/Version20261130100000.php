<?php
namespace App\Migrations;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
final class Version20261130100000 extends AbstractMigration
{
    public function getDescription(): string { return 'Synthèses FEC par société et exercice, et suppression des anciens rôles d’attente.'; }
    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $this->abortIf(!($platform instanceof PostgreSQLPlatform || $platform instanceof SQLitePlatform), 'PostgreSQL ou SQLite requis.');
        // Le schéma d'origine est lu par Doctrine. Une seule nouvelle table est ajoutée.
        if (!$this->connection->createSchemaManager()->tablesExist(['fec_synthese'])) {
            $new = new Schema();
            $t = $new->createTable('fec_synthese');
            $t->addColumn('id',Types::INTEGER,['autoincrement'=>true]);
            $t->addColumn('dossier_id',Types::INTEGER);
            $t->addColumn('cloture',Types::DATE_IMMUTABLE);
            $t->addColumn('donnees',Types::JSON);
            $t->setPrimaryKey(['id']);
            $t->addUniqueIndex(['dossier_id','cloture'],'uniq_fec_dossier_cloture');
            $t->addForeignKeyConstraint('dossier',['dossier_id'],['id'],['onDelete'=>'CASCADE']);
            foreach ($new->toSql($platform) as $sql) { $this->addSql($sql); }
        }
        // Seuls les rôles sont modifiés, jamais les identifiants ou les hashes.
        foreach ($this->connection->fetchAllAssociative('SELECT id, roles FROM app_user') as $u) {
            $old = is_array($u['roles']) ? $u['roles'] : json_decode((string)$u['roles'],true,512,JSON_THROW_ON_ERROR);
            $roles = array_values(array_intersect(['ROLE_USER','ROLE_CHEF_CABINET','ROLE_ADMIN'],(array)$old));
            if (!in_array('ROLE_ADMIN',$roles,true)) { $roles = in_array('ROLE_CHEF_CABINET',$roles,true) ? ['ROLE_CHEF_CABINET'] : ['ROLE_USER']; }
            if ($roles !== $old) { $this->addSql('UPDATE app_user SET roles = ? WHERE id = ?', [json_encode($roles,JSON_THROW_ON_ERROR),$u['id']]); }
        }
    }
    public function down(Schema $schema): void { $this->abortIf(true, 'Retour automatique interdit : perte des synthèses FEC.'); }
}
