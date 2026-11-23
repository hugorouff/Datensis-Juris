<?php

namespace App\Tests\Controller;

use App\Entity\Dossier;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** À exécuter sur une copie de la base : ce scénario crée un dossier et une mission. */
final class QuestionnaireTest extends WebTestCase
{
    public function testBrouillonPuisLecturePdf(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = $em->getRepository(User::class)->findOneBy([]);
        self::assertNotNull($user, 'Préparez une base de test avec un utilisateur.');
        $modele = $em->getRepository(MissionModele::class)->findOneBy(['code' => 'approbation-comptes-ago']);
        self::assertNotNull($modele);
        $dossier = (new Dossier())->setRaisonSociale('Test aperçu');
        $mission = (new Mission())->setDossier($dossier)->setModele($modele)->setTitre('AGOA test');
        $em->persist($dossier);
        $em->persist($mission);
        $em->flush();
        $id = $mission->getId();
        $client->loginUser($user);
        $crawler = $client->request('GET', '/missions/'.$id.'/questionnaire');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('iframe[data-questionnaire-target="preview"]');
        $token = $crawler->filter('input[name="form[_token]"]')->attr('value');
        $client->request('POST', '/missions/'.$id.'/questionnaire?brouillon=1', ['form' => [
            '_token' => $token,
            'chiffre_affaires' => '12345.67',
            'effectif' => '0',
            'observations_cadrage' => 'Test enregistrement',
        ]]);
        self::assertResponseIsSuccessful();
        self::assertTrue(json_decode($client->getResponse()->getContent(), true)['saved']);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $enregistre = $em->find(Mission::class, $id);
        self::assertSame(12345.67, $enregistre->getReponses()['chiffre_affaires']);
        self::assertEquals(0, $enregistre->getReponses()['effectif']);
        $client->request('GET', '/missions/'.$id.'/apercu.pdf');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $client->getResponse()->getContent());
        $client->request('POST', '/missions/'.$id.'/questionnaire?brouillon=1', ['form' => ['_token' => 'invalide', 'chiffre_affaires' => '1']]);
        self::assertResponseStatusCodeSame(422);
        $client->request('POST', '/missions/'.$id.'/questionnaire?brouillon=1', ['form' => ['_token' => $token, 'chiffre_affaires' => 'pas un nombre']]);
        self::assertResponseStatusCodeSame(422);
    }
}
