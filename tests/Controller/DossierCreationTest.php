<?php

namespace App\Tests\Controller;

use App\Entity\Dossier;
use App\Entity\Document;
use App\Entity\DocumentModele;
use App\Entity\Fiche;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\User;
use App\Enum\FicheType;
use App\Service\DocumentExporter;
use App\Service\DocumentGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DossierCreationTest extends WebTestCase
{
    public function testVingtDocumentsPersonnalisesApercuEtConservation(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $modele = $em->getRepository(MissionModele::class)->findOneBy(['code'=>'statuts-constitutifs']);
        self::assertNotNull($modele);
        $associes = [];
        foreach ([['Marc-Antoine','LENGLART','DOMICILE-PRIVE-ALPHA'],['Clémentine','LENGLART','DOMICILE-PRIVE-BETA']] as [$prenom,$nom,$adresse]) {
            $fiche = (new Fiche(FicheType::PERSONNE_PHYSIQUE))->setDonnees([
                'prenom'=>$prenom,'nom'=>$nom,'adresse'=>$adresse,'code_postal'=>'37000','ville'=>'Tours',
                'date_naissance'=>'1980-01-01','lieu_naissance'=>'Commune privée',
                'regime_matrimonial'=>'Marié(e) sous le régime de la communauté légale','conjoint'=>'CONJOINT-TEST',
                'pere'=>'PÈRE-TEST','mere'=>'MÈRE-TEST',
            ]);
            $em->persist($fiche); $associes[]=$fiche;
        }
        $dossier=(new Dossier())->setRaisonSociale('Création test — spécimen')->setFormeJuridique('SCI')->setVille('Tours')->setGreffe('TOURS');
        foreach ($associes as $fiche) { $fiche->setDossier($dossier); }
        $em->persist($dossier); $em->flush();
        $ids=array_map(static fn($f)=>$f->getId(),$associes);
        $mission=(new Mission())->setDossier($dossier)->setModele($modele)->setTitre('Dossier de création test')->setReponses([
            'forme'=>'SCI','denomination'=>'SPÉCIMEN CRÉATION','objet'=>'Gestion des biens du dossier',
            'siege'=>'ADRESSE-SOCIETE-TEST','capital'=>1200,'duree'=>99,'date_signature'=>'2026-11-02',
            'associes'=>$ids,'dirigeant'=>$ids[0],'dirigeants_creation'=>$ids,'option_is'=>'Oui',
            'biens_tva'=>[['reference'=>'BIEN-01','adresse'=>'23 RUE DU GÉNÉRAL DE GAULLE SAINT-AVERTIN','option'=>'Oui']],
        ]);
        $em->persist($mission); $em->flush(); $id=$mission->getId();
        $admin = $em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']);
        $admin->setRoles(['ROLE_ADMIN','ROLE_CHEF_CABINET']); $em->flush();
        $client->loginUser($admin);
        $avant=$em->getRepository(Document::class)->count([]);
        $modelesAvant=$em->getRepository(DocumentModele::class)->count([]);
        $client->request('GET','/missions/'.$id.'/apercus.json');
        self::assertResponseIsSuccessful();
        $liste=json_decode($client->getResponse()->getContent(),true)['documents'];
        self::assertCount(20,$liste);
        $groupes=array_count_values(array_column($liste,'groupe'));
        self::assertSame(['Informations légales'=>1,'Statuts et annexes'=>4,'Courriers'=>7,'Documents anonymisés'=>1,'Documents de formalités'=>5,'Autres documents'=>2],$groupes);
        $em=static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame($avant,$em->getRepository(Document::class)->count([]));
        self::assertSame($modelesAvant,$em->getRepository(DocumentModele::class)->count([]));
        $cle=array_values(array_filter($liste,static fn($p)=>$p['cle']==='creation-statuts-publics'))[0]['cle'];
        $client->request('GET','/missions/'.$id.'/apercu.pdf?document='.rawurlencode($cle));
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-',$client->getResponse()->getContent());
        $em=static::getContainer()->get(EntityManagerInterface::class);
        $mission=$em->find(Mission::class,$id);
        $generator=static::getContainer()->get(DocumentGenerator::class);
        self::assertSame(20,$generator->generer($mission)); $em->flush();
        self::assertCount(20,$mission->getDocuments());
        $public=null; $statuts=null;
        foreach($mission->getDocuments() as $doc) {
            self::assertStringNotContainsString('Erreur dans le modèle',$doc->getContenu());
            if($doc->getCle()==='creation-statuts-publics') $public=$doc;
            if($doc->getCle()==='statuts') $statuts=$doc;
        }
        self::assertNotNull($public); self::assertNotNull($statuts);
        self::assertStringNotContainsString('DOMICILE-PRIVE',$public->getContenu());
        self::assertStringNotContainsString('1980-01-01',$public->getContenu());
        self::assertStringNotContainsString('LENGLART',$public->getContenu());
        $statuts->setContenu('<h1>Correction manuelle conservée</h1>')->setModifie(true);$em->flush();
        $generator->generer($mission);$em->flush();
        self::assertSame('<h1>Correction manuelle conservée</h1>',$statuts->getContenu());
        self::assertCount(20,$mission->getDocuments());
        $exporter=static::getContainer()->get(DocumentExporter::class);
        file_put_contents(dirname(__DIR__, 2).'/var/creation-design-test.pdf',$exporter->pdf($public));
        $docx=$exporter->docx($public);self::assertStringStartsWith('PK',$docx);
        $original=$mission->getReponses();
        $mission->setReponses(array_replace($original,['option_is'=>'Non','biens_tva'=>[]]));
        $generator->generer($mission);$em->flush();
        self::assertCount(18,$mission->getDocuments());
        $mission->setReponses($original);$generator->generer($mission);$em->flush();
        self::assertCount(20,$mission->getDocuments());
        $client->request('GET','/missions/'.$id.'/documents');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(20,'[data-documents-target="card"]');
        self::assertSelectorExists('[data-documents-target="preview"]');
        $client->request('GET','/missions/'.$id.'/questionnaire');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-questionnaire-target="documentSelect"]');
        $client->request('GET','/missions/'.$id.'/apercu.pdf?document=creation-option-tva%3Ahors-dossier');
        self::assertResponseStatusCodeSame(404);
    }
}
