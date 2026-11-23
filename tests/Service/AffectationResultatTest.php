<?php

namespace App\Tests\Service;

use App\Service\AffectationResultat;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AffectationResultatTest extends KernelTestCase
{
    private function base(): array
    {
        return ['forme'=>'SCI','resultat'=>3338.10,'autres_reserves_avant'=>7126.05,'dotation_mode'=>'Aucune dotation','distribution'=>'Non','mouvement_reserves'=>'Non'];
    }
    public function testExempleFourniEtHypotheseDeTaux(): void
    {
        $r=$this->base()+['taux_prelevement'=>31.4];
        $a=AffectationResultat::analyser($r);
        self::assertSame(1046415,$a['enveloppe']);
        self::assertSame(717841,$a['net_enveloppe']);
        self::assertSame(333810,$a['ecart']);
        self::assertFalse($a['valide']);
        $r['affectation_report']=3338.10;
        self::assertTrue(AffectationResultat::analyser($r)['valide']);
    }
    public function testLeTauxDependDuVersementEtNonDeLaCloture(): void
    {
        $r=$this->base()+['date_paiement_dividendes'=>'2025-07-01'];
        self::assertSame(3000,AffectationResultat::analyser($r)['taux']);
        self::assertSame(732491,AffectationResultat::analyser($r)['net_enveloppe']);
        $r['date_paiement_dividendes']='2026-07-01';
        self::assertSame(3140,AffectationResultat::analyser($r)['taux']);
        unset($r['date_paiement_dividendes']);
        self::assertNull(AffectationResultat::analyser($r)['net_enveloppe']);
    }
    public function testVentilationDesReservesNeConsommePasDeuxFoisLeResultat(): void
    {
        $r=['forme'=>'SCI','resultat'=>1000,'autres_reserves_avant'=>2000,'dotation_mode'=>'Montant libre','reserve_legale'=>50,'distribution'=>'Oui','dividendes'=>450,'mouvement_reserves'=>'Oui','affectation_report'=>600,'reserves_vers_dividendes'=>100,'reserves_vers_report'=>200];
        $a=AffectationResultat::analyser($r);
        self::assertTrue($a['valide']);
        self::assertSame(0,$a['ecart']);
        self::assertSame(170000,$a['reserve_apres']);
        self::assertSame(80000,$a['report_apres']);
        self::assertSame(35000,$a['dividendes_resultat']);
        $r['reserves_vers_report']=2500;
        self::assertFalse(AffectationResultat::analyser($r)['valide']);
    }
    public function testReportBeneficiaireEtPlafondDeTresorerie(): void
    {
        $r=['forme'=>'SCI','resultat'=>100,'report_anterieur'=>50,'autres_reserves_avant'=>0,'dotation_mode'=>'Aucune dotation','distribution'=>'Oui','dividendes'=>140,'prelevement_report'=>40,'affectation_report'=>0,'mouvement_reserves'=>'Non'];
        self::assertTrue(AffectationResultat::analyser($r)['valide']);
        $r['plafond_tresorerie']=100;
        self::assertFalse(AffectationResultat::analyser($r)['valide']);
    }
    public function testChoixNonEtMontantPositifSontSignales(): void
    {
        $r=$this->base()+['reserve_legale'=>10,'dividendes'=>50,'prelevement_reserves'=>60];
        self::assertGreaterThanOrEqual(3,count(AffectationResultat::analyser($r)['erreurs']));
    }
    public function testReserveLegaleCommercialeEtPerte(): void
    {
        $r=['forme'=>'SARL','resultat'=>1000.01,'capital'=>10000,'report_anterieur'=>0,'reserve_legale_avant'=>0,'autres_reserves_avant'=>0,'dotation_mode'=>'Aucune dotation','distribution'=>'Non','mouvement_reserves'=>'Non','affectation_report'=>1000.01];
        self::assertSame(5001,AffectationResultat::analyser($r)['minimum_legal_indicatif']);
        self::assertFalse(AffectationResultat::analyser($r)['valide']);
        $r=['forme'=>'SCI','resultat'=>-100,'autres_reserves_avant'=>0,'dotation_mode'=>'Aucune dotation','distribution'=>'Non','mouvement_reserves'=>'Non','affectation_report'=>-100];
        self::assertTrue(AffectationResultat::analyser($r)['valide']);
    }
    public function testMontantsEnCentimesEtAbsenceDeDonnees(): void
    {
        self::assertSame(333810,AffectationResultat::centimes('3 338,10'));
        self::assertSame(712605,AffectationResultat::centimes('7 126,05'));
        self::assertSame(0,AffectationResultat::centimes(0));
        self::assertSame(-1,AffectationResultat::centimes('-0,01'));
        self::assertNull(AffectationResultat::centimes(null));
        self::assertNull(AffectationResultat::centimes('texte'));
        self::assertNull(AffectationResultat::analyser([])['enveloppe']);
    }
}
