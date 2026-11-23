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
        $client->loginUser($em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']));
        $crawler = $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#coordonnees form[name="profil_client"]');
        self::assertSelectorExists('#preferences form[name="preferences"]');
        self::assertSelectorExists('#equipe form[name="utilisateur"]');
        foreach (['credits','factures','commandes','connecteurs'] as $page) { self::assertSelectorNotExists('.nav a[href="/compte/'.$page.'"]'); }
        $client->submit($crawler->selectButton('Enregistrer le profil')->form(['profil_client[cabinet]'=>'Cabinet profil test','profil_client[email]'=>'cabinet@example.fr']));
        self::assertResponseRedirects('/profil#coordonnees', 303);
        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Enregistrer les préférences')->form(['preferences[entete]'=>'ENTETE-PROFIL-TEST','preferences[pied]'=>'PIED-PROFIL-TEST']));
        self::assertResponseRedirects('/profil#preferences', 303);
        $crawler = $client->followRedirect();
        $email = 'profil-'.bin2hex(random_bytes(5)).'@example.fr';
        $client->submit($crawler->selectButton('Créer l’utilisateur')->form(['utilisateur[nom]'=>'Nouveau collaborateur','utilisateur[email]'=>$email,'utilisateur[plainPassword]'=>'SecretTest-2026']));
        self::assertResponseRedirects('/profil#equipe', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#equipe', $email);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $repo = $em->getRepository(EntreeCabinet::class);
        self::assertSame('Cabinet profil test', $repo->findOneBy(['rubrique'=>'gestion'],['id'=>'DESC'])->getDonnees()['cabinet']);
        self::assertSame('ENTETE-PROFIL-TEST', $repo->findOneBy(['rubrique'=>'preferences'],['id'=>'DESC'])->getDonnees()['entete']);
        $user = $em->getRepository(User::class)->findOneBy(['email'=>$email]);
        self::assertNotNull($user);
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'SecretTest-2026'));
        $hash = $user->getPassword(); $id = $user->getId();
        $crawler = $client->request('GET', '/profil?utilisateur='.$id);
        $client->submit($crawler->selectButton('Enregistrer l’utilisateur')->form(['utilisateur[nom]'=>'Collaborateur corrigé','utilisateur[plainPassword]'=>'']));
        self::assertResponseRedirects('/profil#equipe', 303);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame('Collaborateur corrigé', $em->find(User::class, $id)->getNom());
        self::assertSame($hash, $em->find(User::class, $id)->getPassword());
        $client->request('POST', '/profil', ['profil_client'=>['_token'=>'invalide','cabinet'=>'NE PAS ENREGISTRER']]);
        self::assertResponseStatusCodeSame(422);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame('Cabinet profil test', $em->getRepository(EntreeCabinet::class)->findOneBy(['rubrique'=>'gestion'],['id'=>'DESC'])->getDonnees()['cabinet']);
    }

    public function testAnciennesAdressesEtDroitsCollaborateur(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']));
        foreach (['gestion','commandes','factures','credits','connecteurs','preferences'] as $page) {
            $client->request('GET', '/compte/'.$page);
            self::assertResponseRedirects('/profil#'.($page === 'preferences' ? 'preferences' : 'coordonnees'));
        }
        $client->request('GET', '/compte/utilisateurs');
        self::assertResponseRedirects('/profil#equipe', 303);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(User::class)->findOneBy(['email'=>'collab@exemple.fr']));
        $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#coordonnees');
        self::assertSelectorNotExists('.profil-section form');
        self::assertSelectorNotExists('#equipe');
        $client->request('POST', '/profil', ['preferences'=>['entete'=>'interdit']]);
        self::assertResponseStatusCodeSame(403);
    }
}
