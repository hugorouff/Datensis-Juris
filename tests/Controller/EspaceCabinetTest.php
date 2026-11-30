<?php

namespace App\Tests\Controller;

use App\Entity\EntreeCabinet;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EspaceCabinetTest extends WebTestCase
{
    public function testLesPagesDuMenuFonctionnentEtLeRegistreEstPersistant(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(User::class)->findOneBy(['email' => 'admin@exemple.fr']);
        $admin->setRoles(['ROLE_ADMIN','ROLE_CHEF_CABINET']); $em->flush();
        self::assertNotNull($admin);
        $client->loginUser($admin);
        foreach (['/aide/support','/aide/fiches-juridiques','/aide/manuel','/aide/faq'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertStringNotContainsString('pas encore développée', $client->getResponse()->getContent());
        }
        $crawler = $client->request('GET', '/aide/support');
        $form = $crawler->selectButton('Ajouter au registre')->form(['form[titre]' => 'Formalité test', 'form[notes]' => 'Suivi interne']);
        $client->submit($form);
        self::assertResponseRedirects('/aide/support');
        $client->followRedirect();
        self::assertSelectorTextContains('.registre-entry', 'Formalité test');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $entree = $em->getRepository(EntreeCabinet::class)->findOneBy(['titre' => 'Formalité test'], ['id'=>'DESC']);
        self::assertNotNull($entree);
        self::assertSame('Suivi interne', $entree->getDonnees()['notes']);
        $entreeId = $entree->getId();
        $crawler = $client->request('GET', '/registre/'.$entreeId.'/modifier');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('Ajouter au registre')->form(['form[notes]' => 'Détail corrigé']));
        self::assertResponseRedirects('/aide/support');
        $client->followRedirect();
        self::assertSelectorTextContains('.registre-entry', 'Détail corrigé');
        $client->request('GET', '/registre/'.$entreeId.'/pdf');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', $client->getResponse()->getContent());
    }
}
