<?php

namespace App\Tests\Controller;

use App\Entity\Mission;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class GenerationSciTest extends WebTestCase
{
    public function testValidationGenerationPuisExports(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $mission = $em->getRepository(Mission::class)->findOneBy(['titre'=>'Approbation des comptes - 30/06/2025 — reprise SCI']);
        self::assertNotNull($mission, 'Installez le modèle sur la base de test.');
        $id=$mission->getId();
        $admin = $em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']);
        $admin->setRoles(['ROLE_ADMIN','ROLE_CHEF_CABINET']); $em->flush();
        $client->loginUser($admin);
        $crawler = $client->request('GET','/missions/'.$id.'/questionnaire');
        $form = $crawler->selectButton('Enregistrer et générer les documents')->form([
            'form[total_bilan]'=>'100', 'form[balance_mode]'=>'Saisie manuelle',
            'form[mandats][1][fonction]'=>'Gérant', 'form[affectation_report]'=>'3338.10',
            'form[affectation_confirmee]'=>'Oui', 'form[pieces_controlees]'=>'Oui', 'form[validation_dossier]'=>'Oui',
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/missions/'.$id.'/documents');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        $em=static::getContainer()->get(EntityManagerInterface::class);
        $mission=$em->find(Mission::class,$id);
        self::assertCount(4,$mission->getDocuments());
        $docId=$mission->getDocuments()->first()->getId();
        $client->request('GET','/documents/'.$docId.'/docx');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('PK',$client->getResponse()->getContent());
        $client->request('GET','/missions/'.$id.'/documents.zip');
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('PK',$client->getResponse()->getContent());
    }
}
