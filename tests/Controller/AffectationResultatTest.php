<?php

namespace App\Tests\Controller;

use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\User;
use App\Service\DocumentGenerator;
use App\Service\QuestionnaireSci;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AffectationResultatTest extends WebTestCase
{
    public function testAnalyseSauvegardeeEtPreviewSansDecisionAutomatique(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $modele = $em->getRepository(MissionModele::class)->findOneBy(['code' => QuestionnaireSci::CODE]);
        $reference = $em->getRepository(Mission::class)->findOneBy(['modele' => $modele]);
        $r = json_decode(file_get_contents(dirname(__DIR__, 2).'/config/reprise_agrd_immo.json'), true);
        $mission = (new Mission())->setDossier($reference->getDossier())->setModele($modele)->setTitre('Test affectation détaillée')->setReponses($r);
        $em->persist($mission);
        $em->flush();
        $id = $mission->getId();
        $client->loginUser($em->getRepository(User::class)->findOneBy([]));
        $crawler = $client->request('GET', '/missions/'.$id.'/questionnaire');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(22, '[data-questionnaire-target="step"]');
        self::assertSelectorExists('[data-affectation-slot="distribution"]');
        self::assertSelectorExists('fieldset.question-group');
        self::assertSelectorExists('table.collection-table tbody[data-collection][data-prototype]');
        self::assertSelectorExists('.collection-record .record-fields input');
        self::assertSelectorExists('input[type="radio"][name="form[distribution]"][value="Oui"]');
        self::assertSelectorExists('input[type="radio"][name="form[distribution]"][value="Non"]');
        $form = $crawler->selectButton('Enregistrer et générer les documents')->form(['form[taux_prelevement]' => '31.40']);
        $client->request('POST', '/missions/'.$id.'/questionnaire?brouillon=1', $form->getPhpValues());
        self::assertResponseIsSuccessful();
        $json = json_decode($client->getResponse()->getContent(), true);
        self::assertTrue($json['saved']);
        self::assertFalse($json['analyse']['valide']);
        self::assertSame(1046415, $json['analyse']['enveloppe']);
        self::assertSame(717841, $json['analyse']['net_enveloppe']);
        self::assertSame(333810, $json['analyse']['ecart']);
        self::assertStringContainsString('7 178,41', $json['fragmentsAffectation']['distribution']);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertCount(0, $em->find(Mission::class, $id)->getDocuments());

        $crawler = $client->request('GET', '/missions/'.$id.'/questionnaire');
        $form = $crawler->selectButton('Enregistrer et générer les documents')->form(['form[affectation_report]' => '3338.10']);
        $client->request('POST', '/missions/'.$id.'/questionnaire?brouillon=1', $form->getPhpValues());
        $json = json_decode($client->getResponse()->getContent(), true);
        self::assertTrue($json['analyse']['valide']);
        self::assertSame(0, $json['analyse']['ecart']);

        $crawler = $client->request('GET', '/missions/'.$id.'/questionnaire');
        $form = $crawler->selectButton('Enregistrer et générer les documents')->form(['form[dividendes]' => '100']);
        $client->request('POST', '/missions/'.$id.'/questionnaire?brouillon=1', $form->getPhpValues());
        $json = json_decode($client->getResponse()->getContent(), true);
        self::assertFalse($json['analyse']['valide']);
        self::assertStringContainsString('incompatible', implode(' ', $json['analyse']['erreurs']));
        $client->submit($form);
        self::assertResponseStatusCodeSame(422);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $stored = $em->find(Mission::class, $id);
        self::assertEquals(100, $stored->getReponses()['dividendes']);
        self::assertSame('Non', $stored->getReponses()['distribution']);
        self::assertCount(0, $stored->getDocuments());
        $client->request('GET', '/missions/'.$id.'/apercu.pdf');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF-', $client->getResponse()->getContent());
        file_put_contents(dirname(__DIR__, 2).'/var/affectation-preview-qa.pdf', $client->getResponse()->getContent());

        // Les actes consolident les transferts, sans modifier les réponses brutes.
        $r = array_replace($r, ['resultat'=>100, 'report_anterieur'=>50, 'distribution'=>'Oui', 'dividendes'=>140, 'prelevement_report'=>40, 'affectation_report'=>0]);
        $stored = static::getContainer()->get(EntityManagerInterface::class)->find(Mission::class, $id);
        $stored->setReponses($r);
        $context = static::getContainer()->get(DocumentGenerator::class)->contexte($stored);
        self::assertEquals(10, $context['d']['report_apres']);
        self::assertEquals(50, $context['d_brut']['report_anterieur']);
    }
}
