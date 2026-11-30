<?php
namespace App\Tests\Controller;

use App\Entity\{Dossier, Document, Fiche, Mission, User};
use App\Enum\FicheType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PortefeuilleCloisonneTest extends WebTestCase
{
    public function testAffectationsEtAccesDirects(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $admin = (new User())->setNom('Administrateur global')->setEmail('admin-'.$suffix.'@example.fr')->setRoles(['ROLE_ADMIN','ROLE_CHEF_CABINET'])->setPassword('unused');
        $collab = (new User())->setNom('Collaborateur')->setEmail('collab-'.$suffix.'@example.fr')->setRoles(['ROLE_USER'])->setPassword('unused');
        $a = (new Dossier())->setRaisonSociale('SOCIETE-A-'.$suffix)->addCollaborateur($collab);
        $b = (new Dossier())->setRaisonSociale('SOCIETE-B-'.$suffix)->setConfidentiel(false);
        $ma = (new Mission())->setDossier($a)->setTitre('Mission A');
        $mb = (new Mission())->setDossier($b)->setTitre('Mission B');
        $db = (new Document())->setMission($mb)->setTitre('Document secret B')->setCle('test');
        $fa = (new Fiche(FicheType::PERSONNE_PHYSIQUE))->setDossier($a)->setDonnees(['nom'=>'CONTACT-A-'.$suffix]);
        $fb = (new Fiche(FicheType::PERSONNE_PHYSIQUE))->setDossier($b)->setDonnees(['nom'=>'CONTACT-B-'.$suffix]);
        foreach ([$admin,$collab,$a,$b,$ma,$mb,$db,$fa,$fb] as $entity) { $em->persist($entity); }
        $em->flush();
        $aId=$a->getId(); $bId=$b->getId(); $mbId=$mb->getId(); $dbId=$db->getId(); $fbId=$fb->getId(); $adminId=$admin->getId();
        $client->loginUser($collab);
        $client->request('GET','/dossiers');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('SOCIETE-A-'.$suffix, $client->getResponse()->getContent());
        self::assertStringNotContainsString('SOCIETE-B-'.$suffix, $client->getResponse()->getContent());
        $client->request('GET','/dossiers/'.$aId.'/permanent');
        self::assertResponseIsSuccessful();
        $client->request('GET','/dossiers/'.$aId.'/modifier');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name^="dossier[collaborateurs]"]');
        foreach (['/dossiers/'.$bId, '/dossiers/'.$bId.'/permanent', '/dossiers/'.$bId.'/fec', '/missions/'.$mbId, '/documents/'.$dbId.'/pdf', '/base-de-donnees/personnes-physiques/'.$fbId, '/base-de-donnees/personnes-physiques?dossier='.$bId] as $url) {
            $client->request('GET',$url);
            self::assertResponseStatusCodeSame(404);
        }
        foreach (['/dossiers/nouveau','/profil','/base-de-donnees/personnes-physiques'] as $url) {
            $client->request('GET',$url);
            self::assertResponseStatusCodeSame(403);
        }
        $client->request('GET','/dossiers/'.$aId.'/fec');
        self::assertResponseIsSuccessful();
        $client->request('GET','/administration/notifications');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST','/dossiers/'.$aId.'/supprimer');
        self::assertResponseStatusCodeSame(403);
        $em=static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->find(User::class,$adminId));
        $client->request('GET','/dossiers/'.$bId.'/permanent');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('CONTACT-B-'.strtoupper($suffix), $client->getResponse()->getContent());
        $client->request('GET','/dossiers/'.$aId.'/permanent');
        self::assertResponseIsSuccessful();
    }
}
