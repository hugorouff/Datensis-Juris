<?php
namespace App\Tests\Controller;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
final class RegistrationTest extends WebTestCase
{
    public function testInscriptionAutomatiqueSansAffectation(): void
    {
        $client = static::createClient();
        $email = 'inscription-'.bin2hex(random_bytes(6)).'@example.fr';
        $crawler = $client->request('GET','/register');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Créer mon compte')->form([
            'form[nom]'=>'Collaborateur test', 'form[email]'=>$email, 'form[fonction]'=>'ROLE_CHEF_CABINET',
            'form[password][first]'=>'Test-Inscription-2026', 'form[password][second]'=>'Test-Inscription-2026',
        ]));
        self::assertResponseRedirects('/connexion',303);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = $em->getRepository(User::class)->findOneBy(['email'=>$email]);
        self::assertNotNull($user);
        self::assertSame(['ROLE_USER'],$user->getRoles());
        $n=$em->getRepository(\App\Entity\EntreeCabinet::class)->findOneBy(['rubrique'=>'notification-inscription'],['id'=>'DESC']);
        self::assertSame($email,$n->getDonnees()['email']);
        self::assertSame('ROLE_CHEF_CABINET',$n->getDonnees()['fonction']);
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user,'Test-Inscription-2026'));
        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Se connecter')->form(['_username'=>$email,'_password'=>'Test-Inscription-2026']));
        self::assertResponseRedirects('/');
        $client->request('GET','/dossiers');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty','Aucune société accessible');
        $client->request('GET','/profil');
        self::assertResponseStatusCodeSame(403);
    }
}
