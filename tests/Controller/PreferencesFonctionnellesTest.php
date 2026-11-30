<?php

namespace App\Tests\Controller;

use App\Entity\Document;
use App\Entity\Dossier;
use App\Entity\EntreeCabinet;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\User;
use App\Service\DocumentExporter;
use App\Service\PreferencesCabinet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PreferencesFonctionnellesTest extends WebTestCase
{
    private ?int $preferencesId = null;

    private function ouvrir(): array
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $entree = (new EntreeCabinet())->setRubrique('preferences')->setTitre('Préférences test')->setDonnees(PreferencesCabinet::DEFAUTS);
        $em->persist($entree); $em->flush(); $this->preferencesId = $entree->getId();
        $admin = $em->getRepository(User::class)->findOneBy(['email'=>'admin@exemple.fr']);
        $admin->setRoles(['ROLE_ADMIN','ROLE_CHEF_CABINET']); $em->flush();
        $client->loginUser($admin);
        return [$client, $em];
    }

    protected function tearDown(): void
    {
        if ($this->preferencesId !== null) {
            $em = static::getContainer()->get(EntityManagerInterface::class);
            if ($p = $em->find(EntreeCabinet::class, $this->preferencesId)) { $em->remove($p); $em->flush(); }
        }
        parent::tearDown();
    }

    public function testPreferencesEnregistreesUtiliseesDansLesExports(): void
    {
        [$client,$em] = $this->ouvrir();
        $modele = $em->getRepository(MissionModele::class)->findOneBy([]);
        $dossier = (new Dossier())->setRaisonSociale('Cabinet préférences');
        $mission = (new Mission())->setDossier($dossier)->setModele($modele)->setTitre('Mission préférences');
        $document = (new Document())->setMission($mission)->setCle('statuts')->setTitre('Pièce test')->setContenu('<h1>Pièce test</h1><p>3 338,10 €</p>');
        foreach ([$dossier,$mission,$document] as $objet) { $em->persist($objet); } $em->flush();
        $id = $document->getId(); $missionId = $mission->getId();
        $crawler = $client->request('GET', '/profil');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#pref-documents'); self::assertSelectorExists('#pref-questionnaires'); self::assertSelectorExists('#pref-dossiers');
        $form = $crawler->selectButton('Enregistrer les préférences')->form([
            'preferences[word]'=>false,'preferences[html]'=>true,'preferences[numerotation]'=>[],
            'preferences[presentation]'=>'contraste','preferences[taille]'=>'12','preferences[interligne]'=>'1.7',
            'preferences[nommage]'=>'{{dossier}}-{{livrable}}-v{{version_livrable}}',
            'preferences[quitus_defaut]'=>'Oui','preferences[expert_defaut]'=>'Oui','preferences[client_defaut]'=>'Non','preferences[dossier_confidentiel_defaut]'=>'Oui',
        ]);
        $client->submit($form); self::assertResponseRedirects('/profil#preferences',303);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $prefs = static::getContainer()->get(PreferencesCabinet::class);
        self::assertFalse($prefs->lire()['word']); self::assertTrue($prefs->lire()['html']);
        self::assertSame('Oui', $prefs->appliquerQuestionnaire([])['quitus']);
        self::assertSame('Non', $prefs->appliquerQuestionnaire(['quitus'=>'Non'])['quitus']);
        $crawler = $client->request('GET','/dossiers/nouveau');
        self::assertSame('1', $crawler->filter('select[name="dossier[expertComptable]"] option[selected]')->attr('value'));
        self::assertSame('0', $crawler->filter('select[name="dossier[clientCabinet]"] option[selected]')->attr('value'));
        self::assertSame('1', $crawler->filter('select[name="dossier[confidentiel]"] option[selected]')->attr('value'));
        $client->request('GET','/documents/'.$id.'/html'); self::assertResponseIsSuccessful();
        self::assertStringContainsString('#111111', $client->getResponse()->getContent());
        self::assertStringContainsString('font-size:12pt', $client->getResponse()->getContent());
        self::assertStringContainsString('v1.html', $client->getResponse()->headers->get('Content-Disposition'));
        $client->request('GET','/missions/'.$missionId.'/documents.zip'); self::assertResponseIsSuccessful();
        $fichier = tempnam(sys_get_temp_dir(),'zip-preferences'); file_put_contents($fichier,$client->getResponse()->getContent());
        $zip = new \ZipArchive(); $zip->open($fichier); self::assertSame(2,$zip->numFiles);
        $noms = [$zip->getNameIndex(0),$zip->getNameIndex(1)]; self::assertStringEndsWith('.pdf',$noms[0]); self::assertStringEndsWith('.html',$noms[1]);
        $zip->close(); unlink($fichier);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $document = $em->find(Document::class,$id); $document->setContenu('<h1>Révision 2</h1>'); $em->flush(); self::assertSame(2,$document->getVersion());
        self::assertStringContainsString('v2.pdf',static::getContainer()->get(DocumentExporter::class)->nomFichier($document,'pdf'));
        $client->request('GET','/profil/apercu.pdf'); self::assertResponseIsSuccessful(); self::assertStringStartsWith('%PDF-',$client->getResponse()->getContent());
        file_put_contents(dirname(__DIR__,2).'/var/preferences-qa.pdf',$client->getResponse()->getContent());
    }

    public function testLogoEtValidationSansEffacerLeLogoExistant(): void
    {
        [$client] = $this->ouvrir();
        $crawler = $client->request('GET','/profil');
        $png = tempnam(sys_get_temp_dir(),'logo-');
        file_put_contents($png,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $form = $crawler->selectButton('Enregistrer les préférences')->form();
        $client->request('POST','/profil',$form->getPhpValues(),['preferences'=>['logo_fichier'=>new UploadedFile($png,'logo.png','image/png',null,true)]]);
        self::assertResponseRedirects('/profil#preferences',303);
        $logo = static::getContainer()->get(PreferencesCabinet::class)->lire()['logo']; self::assertStringStartsWith('data:image/png;base64,',$logo);
        $crawler = $client->followRedirect();
        $client->submit($crawler->selectButton('Enregistrer les préférences')->form(['preferences[nommage]'=>'{{variable_inconnue}}/../']));
        self::assertResponseStatusCodeSame(422);
        self::assertSame($logo,static::getContainer()->get(PreferencesCabinet::class)->lire()['logo']);
        $crawler = $client->request('GET','/profil');
        $client->submit($crawler->selectButton('Enregistrer les préférences')->form(['preferences[supprimer_logo]'=>true]));
        self::assertResponseRedirects('/profil#preferences',303); self::assertNull(static::getContainer()->get(PreferencesCabinet::class)->lire()['logo']);
        @unlink($png);
    }

    public function testDossierConfidentielFiltreListesEtAccesDirects(): void
    {
        [$client,$em] = $this->ouvrir();
        $collab = $em->getRepository(User::class)->findOneBy(['email'=>'collab@exemple.fr']);
        $autre = (new User())->setEmail('autre-'.bin2hex(random_bytes(5)).'@example.fr')->setNom('Autre collaborateur');
        $dossier = (new Dossier())->setRaisonSociale('DOSSIER-CONFIDENTIEL-TEST')->setConfidentiel(true)->addCollaborateur($collab);
        $mission = (new Mission())->setDossier($dossier)->setModele($em->getRepository(MissionModele::class)->findOneBy([]))->setTitre('Mission confidentielle');
        $doc = (new Document())->setMission($mission)->setCle('test-confidentiel')->setTitre('Acte privé')->setContenu('<p>Document privé</p>');
        foreach ([$autre,$dossier,$mission,$doc] as $objet) { $em->persist($objet); } $em->flush();
        $dossierId=$dossier->getId(); $missionId=$mission->getId(); $docId=$doc->getId();
        $client->loginUser($autre);
        foreach (['/dossiers/'.$dossierId,'/missions/'.$missionId.'/questionnaire','/documents/'.$docId.'/pdf'] as $url) { $client->request('GET',$url); self::assertResponseStatusCodeSame(404); }
        $client->request('GET','/dossiers?q=DOSSIER-CONFIDENTIEL-TEST'); self::assertResponseIsSuccessful(); self::assertSelectorNotExists('a[href="/dossiers/'.$dossierId.'"]');
        $em = static::getContainer()->get(EntityManagerInterface::class); $client->loginUser($em->getRepository(User::class)->findOneBy(['email'=>'collab@exemple.fr']));
        $client->request('GET','/dossiers/'.$dossierId); self::assertResponseIsSuccessful();
        $client->request('GET','/documents/'.$docId.'/pdf'); self::assertResponseIsSuccessful();
    }

    public function testFeuillePresencePaysageCouvertureEtNumerotation(): void
    {
        [, $em] = $this->ouvrir();
        $p = $em->find(EntreeCabinet::class,$this->preferencesId);
        $p->setDonnees(array_replace(PreferencesCabinet::DEFAUTS,['presence_format'=>'paysage_compact','presence_couverture'=>true,'numerotation'=>['feuille-presence']]));
        $em->flush();
        $doc = (new Document())->setCle('feuille-presence')->setTitre('Feuille de présence')->setContenu('<h1>Émargement</h1><table><tr><th>Associé</th><th>Signature</th></tr><tr><td>Associé de test</td><td></td></tr></table>');
        $exporter = static::getContainer()->get(DocumentExporter::class);
        $html = $exporter->html($doc);
        self::assertStringContainsString('page-break-after:always',$html);
        $pdf = $exporter->pdf($doc);
        self::assertSame(1,preg_match('/\/MediaBox\s*\[([\d.]+) ([\d.]+) ([\d.]+) ([\d.]+)\]/',$pdf,$cadre));
        self::assertGreaterThan((float) $cadre[4],(float) $cadre[3]);
        self::assertSame(2,preg_match_all('/\/Type\s*\/Page\b/',$pdf));
        self::assertTrue(static::getContainer()->get(PreferencesCabinet::class)->numeros($doc));
        self::assertFalse(static::getContainer()->get(PreferencesCabinet::class)->numeros((new Document())->setCle('autre-document')));
    }
}
