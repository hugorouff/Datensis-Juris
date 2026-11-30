<?php
namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EspaceAdministrationTest extends WebTestCase
{
    public function testAdministrateurSeulPuisActivationEtRetraitDuRole(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = (new User())->setNom('Admin uniquement')->setEmail('admin-seul-'.bin2hex(random_bytes(6)).'@example.fr')->setRoles(['ROLE_ADMIN'])->setPassword('hash-inchange');
        $em->persist($admin); $em->flush(); $id = $admin->getId();
        $client->loginUser($admin);
        $client->request('GET', '/');
        self::assertResponseRedirects('/profil');
        $client->followRedirect();
        self::assertSelectorExists('#equipe');
        self::assertSelectorNotExists('#coordonnees');
        self::assertSelectorNotExists('#preferences');
        self::assertSelectorNotExists('.nav a[href="/dossiers"]');
        self::assertSelectorNotExists('.topbar .search');
        foreach (['/dossiers', '/dossiers/nouveau', '/dossiers/export.csv', '/outils/audit-fec', '/modeles', '/profil/apercu.pdf'] as $url) {
            $client->request('GET', $url); self::assertResponseStatusCodeSame(403);
        }
        $client->request('POST','/profil',['preferences'=>['entete'=>'interdit']]);
        self::assertResponseStatusCodeSame(403);
        $crawler = $client->request('GET','/profil?utilisateur='.$id);
        $client->submit($crawler->selectButton('Enregistrer les rôles')->form(['utilisateur[roles]'=>['ROLE_USER']]));
        self::assertResponseRedirects('/profil#equipe',303);
        $client->followRedirect();
        self::assertSelectorExists('.nav a[href="/dossiers"]');
        $client->request('GET','/dossiers'); self::assertResponseIsSuccessful();
        $client->request('GET','/dossiers/nouveau'); self::assertResponseStatusCodeSame(403);
        $crawler = $client->request('GET','/profil?utilisateur='.$id);
        $client->submit($crawler->selectButton('Enregistrer les rôles')->form(['utilisateur[roles]'=>['ROLE_CHEF_CABINET']]));
        self::assertResponseRedirects('/profil#equipe',303);
        $client->followRedirect();
        self::assertSelectorExists('#preferences');
        $client->request('GET','/dossiers/nouveau'); self::assertResponseIsSuccessful();
        $crawler = $client->request('GET','/profil?utilisateur='.$id);
        $client->submit($crawler->selectButton('Enregistrer les rôles')->form(['utilisateur[roles]'=>[]]));
        self::assertResponseRedirects('/profil#equipe',303);
        $client->followRedirect();
        self::assertSelectorNotExists('.nav a[href="/dossiers"]');
        $client->request('GET','/dossiers'); self::assertResponseStatusCodeSame(403);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(['ROLE_ADMIN'], $em->find(User::class,$id)->getRoles());
        self::assertSame('hash-inchange', $em->find(User::class,$id)->getPassword());
    }
}
