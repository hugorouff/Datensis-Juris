<?php
chdir(dirname(__DIR__));
require getcwd().'/vendor/autoload.php';
use App\Entity\Dossier;
use App\Entity\MissionModele;
use App\Enum\MissionType;
use App\Service\FecImport;
use App\Service\FecMissions;
use App\Service\Chronologie;
use App\Service\QuestionnaireCatalogue;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\EntityManager;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
function check(bool $c,string $message):void{if(!$c)throw new RuntimeException($message);echo "OK $message\n";}
// Fixture synthétique autonome ; en option, passer le FEC de démonstration complet.
$temp = null;
$path = $argv[1] ?? null;
if (!$path) {
    $path = $temp = tempnam(sys_get_temp_dir(),'juris-fec-');
    $h = 'JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';
    $ecritures = [
        ['AN','20250101', [['512000',30000,0],['101000',0,20000],['110000',0,10000]]],
        ['VE','20250201', [['512000',167400,0],['706000',0,139500],['445710',0,27900]]],
        ['AC','20250301', [['604000',33900,0],['445660',6780,0],['512000',0,40680]]],
        ['AC','20250401', [['218300',6000,0],['445620',1200,0],['404000',0,7200]]],
        ['OD','20251231', [['641000',36000,0],['512000',0,36000],['645000',14400,0],['512000',0,14400],['681120',100,0],['281830',0,100]]],
    ];
    $lignes = [$h];
    foreach ($ecritures as $n=>[$journal,$date,$comptes]) {
        foreach ($comptes as [$compte,$d,$c]) {
            $lignes[] = implode('|',[$journal,$journal,(string)($n+1),$date,$compte,'Compte','','','TEST'.($n+1),$date,'Test',(string)$d,(string)$c,'','',$date,'','']);
        }
    }
    file_put_contents($path,implode("\n",$lignes)."\n");
}
try { $f=(new FecImport())->analyser($path,'123456789FEC20251231.txt',null); }
finally { if ($temp !== null) { unlink($temp); } }

$d=(new Dossier())->setRaisonSociale('Société de test')->setFormeJuridique('SASU')->setSiren('123456789')->setCapital('20000.00')->setAdresse('1 rue de test')->setCodePostal('28000')->setVille('Chartres');
$m=(new MissionModele())->setCode('approbation-comptes-associe-unique')->setNom('Approbation')->setCategorie(MissionType::JURIDIQUE_ANNUEL);
$r=FecMissions::propositions($d,$m,$f);
foreach(['resultat'=>55100,'chiffre_affaires'=>139500,'total_actif'=>120200,'total_passif'=>120200,'capitaux_propres'=>85100,'banque'=>106320,'salaires_seuls'=>36000,'cotisations_salariales'=>14400,'capital_comptable'=>20000,'immobilisations_nettes'=>5900,'amortissements_depreciations'=>100,'report_anterieur'=>10000,'date_ouverture'=>'2025-01-01','exercice_clos'=>'2025-12-31','denomination'=>'Société de test'] as $k=>$v){check(isset($r[$k])&&$r[$k]==$v,"$k = $v");}
check(!isset($r['total_bilan'])&&!isset($r['date_ag'])&&!isset($r['dividendes']),'aucune validation ou décision inventée');
check(count($r['dettes'])===2 && count($r['creances'])===2,'détails de dettes et créances');
check(FecMissions::completerVides(['capital'=>0,'forme'=>'Non','resultat'=>null,'denomination'=>'Saisie'],['capital'=>2,'forme'=>'Oui','resultat'=>1,'denomination'=>'Autre'])===['capital'=>0,'forme'=>'Non','resultat'=>1,'denomination'=>'Saisie'],'conservation des saisies et des zéros');
$cfg=ORMSetup::createAttributeMetadataConfiguration([getcwd().'/src/Entity'],true);
$cfg->enableNativeLazyObjects(true);
$em=new EntityManager(DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]),$cfg);
$c=new Container();$c->set('security.token_storage',new TokenStorage());
$service=new FecMissions($em,new Chronologie($em,new Security($c)));
$em->persist($d);$em->persist($m);
$b=$service->preparer($d,$f,[$m]);check($b['creees']===1 && $d->getMissions()->count()===1,'création mission brouillon sans base');
$b=$service->preparer($d,$f,[$m]);check($b['creees']===0 && $d->getMissions()->count()===1,'nouvelle exécution sans doublon');
$mission=$d->getMissions()->first();$avant=$mission->getReponses();$avant['resultat']=123.45;$mission->setReponses($avant);$b=$service->preparer($d,$f,[$m]);check($mission->getReponses()['resultat']===123.45,'préservation du résultat modifié');
check($mission->getStatut()->value==='a_completer','statut à compléter');
$general=(new MissionModele())->setCode(FecMissions::MODELE_GENERAL)->setNom('Préparation générale')->setCategorie(MissionType::JURIDIQUE_ANNUEL);
$b=$service->preparer($d,$f,[$general]);check($b['creees']===0 && $d->getMissions()->count()===1,'pas de doublon entre modèle général et spécifique');
$autre=(new MissionModele())->setCode('test-identite')->setNom('Test identité')->setQuestionnaire([['name'=>'denomination'],['name'=>'resultat','type'=>'number']]);
$identite=FecMissions::propositions($d,$autre,$f);check($identite['denomination']==='Société de test'&&!isset($identite['resultat'])&&!isset($identite['_fec_source']['indicateurs']),'mission non annuelle : identité sans données comptables');
check(FecMissions::codeRecommande('SASU')==='approbation-comptes-associe-unique' && FecMissions::codeRecommande('SCI')===App\Service\QuestionnaireSci::CODE,'choix des modèles spécifiques');
$g=(new ReflectionClass(App\Service\DocumentGenerator::class))->newInstanceWithoutConstructor();
$cmd=file_get_contents(getcwd().'/src/Command/InstallerFecMissionsCommand.php');preg_match_all("/<<<'TWIG'\n(.*?)\nTWIG/s",$cmd,$matches);
foreach($matches[1] as $i=>$tpl){$html=$g->rendre($tpl,['d'=>$r,'dossier'=>['raison_sociale'=>'Société de test','siren'=>'123456789','forme_juridique'=>'SASU']]);check(strlen($html)>100,'rendu Twig projet '.($i+1));}
echo "Champs proposés: ".(count($r)-1)."\n";
