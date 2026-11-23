<?php

namespace App\Tests\Controller;

use App\Entity\Dossier;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\User;
use App\Service\ParcoursAnnuel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ParcoursAnnuelTest extends WebTestCase
{
    public function testAncienneMissionAfficheLes22EtapesEtConserveSaReponse(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $modele = $em->getRepository(MissionModele::class)->findOneBy(['code' => 'approbation-comptes-ago']);
        $user = $em->getRepository(User::class)->findOneBy([]);
        self::assertNotNull($modele);
        self::assertCount(22, ParcoursAnnuel::etapes($modele));
        $dossier = (new Dossier())->setRaisonSociale('Ancienne mission')->setFormeJuridique('SAS');
        $mission = (new Mission())->setDossier($dossier)->setModele($modele)->setTitre('Reprise existante')->setReponses(['resultat' => 321.99, '_origine' => 'à conserver']);
        $em->persist($dossier); $em->persist($mission); $em->flush();
        $id = $mission->getId();
        $client->loginUser($user);
        $crawler = $client->request('GET', '/missions/'.$id.'/questionnaire');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(22, '[data-questionnaire-target="step"]');
        self::assertSelectorCount(22, '[data-questionnaire-target="stepButton"]');
        foreach (['Thématiques', 'Commissaires aux comptes', 'Abandons de créances', 'Signature électronique', 'Validation'] as $titre) {
            self::assertSelectorTextContains('.parcours-navigation', $titre);
        }
        $form = $crawler->selectButton('Enregistrer et générer les documents')->form();
        $valeurs = $form->getPhpValues();
        $valeurs['form']['resultat'] = '456.78';
        $valeurs['etapes_vues'] = '0,1,15';
        $client->request('POST', '/missions/'.$id.'/questionnaire?brouillon=1', $valeurs);
        self::assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        self::assertTrue($data['saved']);
        self::assertCount(22, $data['progression']['etapes']);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $enregistre = $em->find(Mission::class, $id);
        self::assertSame(456.78, $enregistre->getReponses()['resultat']);
        self::assertSame('à conserver', $enregistre->getReponses()['_origine']);
        $client->request('GET', '/missions/'.$id.'/apercu.pdf');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', $client->getResponse()->getContent());
    }
}
