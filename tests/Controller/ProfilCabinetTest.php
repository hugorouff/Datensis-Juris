<?php

namespace App\Tests\Controller;

use App\Entity\EntreeCabinet;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ProfilCabinetTest extends WebTestCase
{
    public function testProfilPreferencesEtUtilisateursSurLaMemePage(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']);
        $admin->setRoles(['ROLE_ADMIN','ROLE_CHEF_CABINET']); $em->flush();
        $client->loginUser($admin);
        $crawler = $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#coordonnees form[name="profil_client"]');
        self::assertSelectorExists('#preferences form[name="preferences"]');
        self::assertSelectorExists('#equipe');
        self::assertSelectorNotExists('#equipe input[type="password"]');
        foreach (['credits','factures','commandes','connecteurs'] as $page) { self::assertSelectorNotExists('.nav a[href="/compte/'.$page.'"]'); }
        $client->submit($crawler->selectButton('Enregistrer le profil')->form(['profil_client[cabinet]'=>'Cabinet profil test','profil_client[email]'=>'cabinet@example.fr']));
        self::assertResponseRedirects('/profil#coordonnees', 303);
        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Enregistrer les préférences')->form(['preferences[entete]'=>'ENTETE-PROFIL-TEST','preferences[pied]'=>'PIED-PROFIL-TEST']));
        self::assertResponseRedirects('/profil#preferences', 303);
        $crawler = $client->followRedirect();
        $email = 'profil-'.bin2hex(random_bytes(5)).'@example.fr';
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $repo = $em->getRepository(EntreeCabinet::class);
        self::assertSame('Cabinet profil test', $repo->findOneBy(['rubrique'=>'gestion'],['id'=>'DESC'])->getDonnees()['cabinet']);
        self::assertSame('ENTETE-PROFIL-TEST', $repo->findOneBy(['rubrique'=>'preferences'],['id'=>'DESC'])->getDonnees()['entete']);
        $user = (new User())->setNom('Collaborateur test')->setEmail($email)->setRoles(['ROLE_USER'])->setPassword('hash-inchange');
        $em->persist($user); $em->flush(); $id=$user->getId();
        $crawler = $client->request('GET', '/profil?utilisateur='.$id);
        self::assertSelectorNotExists('input[name="utilisateur[plainPassword]"]');
        $client->submit($crawler->selectButton('Enregistrer les rôles')->form(['utilisateur[roles]'=>'ROLE_CHEF_CABINET']));
        self::assertResponseRedirects('/profil#equipe',303);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(['ROLE_CHEF_CABINET'],$em->find(User::class,$id)->getRoles());
        self::assertSame('hash-inchange',$em->find(User::class,$id)->getPassword());
        $admin = $em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']);
        $adminId=$admin->getId();
        $crawler=$client->request('GET','/profil?utilisateur='.$adminId);
        self::assertSelectorNotExists('input[name="utilisateur[roles][]"][value="ROLE_ADMIN"]');
        $client->submit($crawler->selectButton('Enregistrer les rôles')->form(['utilisateur[roles]'=>['ROLE_CHEF_CABINET','ROLE_USER']]));
        self::assertResponseRedirects('/profil#equipe',303);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(['ROLE_USER','ROLE_CHEF_CABINET','ROLE_ADMIN'],$em->find(User::class,$adminId)->getRoles());
        $client->loginUser($em->find(User::class,$adminId));
        $client->request('POST', '/profil', ['profil_client'=>['_token'=>'invalide','cabinet'=>'NE PAS ENREGISTRER']]);
        self::assertResponseStatusCodeSame(422);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame('Cabinet profil test', $em->getRepository(EntreeCabinet::class)->findOneBy(['rubrique'=>'gestion'],['id'=>'DESC'])->getDonnees()['cabinet']);
    }

    public function testAnciennesAdressesEtDroitsCollaborateur(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']);
        $admin->setRoles(['ROLE_ADMIN','ROLE_CHEF_CABINET']); $em->flush();
        $client->loginUser($admin);
        foreach (['gestion','commandes','factures','credits','connecteurs','preferences'] as $page) {
            $client->request('GET', '/compte/'.$page);
            self::assertResponseRedirects('/profil#'.($page === 'preferences' ? 'preferences' : 'coordonnees'));
        }
        $client->request('GET', '/compte/utilisateurs');
        self::assertResponseRedirects('/profil#equipe', 303);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(User::class)->findOneBy(['email'=>'collab@exemple.fr']));
        $client->request('GET', '/profil');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/profil', ['preferences'=>['entete'=>'interdit']]);
        self::assertResponseStatusCodeSame(403);
    }
}
