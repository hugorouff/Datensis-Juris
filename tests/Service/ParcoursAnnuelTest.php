<?php

namespace App\Tests\Service;

use App\Entity\MissionModele;
use App\Enum\MissionType;
use App\Service\ParcoursAnnuel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ParcoursAnnuelTest extends KernelTestCase
{
    public function testLesChampsPersonnalisesNeSontPasEcrases(): void
    {
        $modele = (new MissionModele())->setCode('mon-annuel')->setCategorie(MissionType::JURIDIQUE_ANNUEL)->setQuestionnaire([
            ['name'=>'heure_ag','label'=>'Heure personnalisée','type'=>'text'],
            ['name'=>'controle_maison','label'=>'Contrôle cabinet','type'=>'textarea'],
        ]);
        $champs = ParcoursAnnuel::champs($modele);
        $parNom = array_column($champs, null, 'name');
        self::assertSame('Heure personnalisée', $parNom['heure_ag']['label']);
        self::assertSame('Contrôle cabinet', $parNom['controle_maison']['label']);
        self::assertSame(count($champs), count($parNom));
        self::assertCount(22, ParcoursAnnuel::etapes($modele));
    }
}
