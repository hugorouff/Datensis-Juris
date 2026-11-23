<?php

namespace App\Tests\Service;

use App\Service\CadrageAnnuel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CadrageAnnuelTest extends KernelTestCase
{
    public function testLesAbsencesNeCreentPasDeFauxEcarts(): void
    {
        self::assertSame([], CadrageAnnuel::alertes(['total_bilan' => 1200, 'total_liasse' => null]));
        self::assertCount(1, CadrageAnnuel::alertes(['total_bilan' => 1200, 'total_liasse' => 0]));
    }

    public function testAffectationInclutLeReportEtLesReserves(): void
    {
        self::assertSame([], CadrageAnnuel::alertes(['resultat' => 100, 'report_anterieur' => 50, 'dividendes' => 140]));
        self::assertCount(1, CadrageAnnuel::alertes(['resultat' => 100, 'reserve_legale' => 20, 'dividendes' => 90]));
    }
}
