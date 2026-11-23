<?php

namespace App\Tests\Service;

use App\Service\QuestionnaireSci;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class QuestionnaireSciTest extends KernelTestCase
{
    public function testUneAffectationInacheveeResteBloquante(): void
    {
        $r = json_decode(file_get_contents(dirname(__DIR__, 2).'/config/reprise_agrd_immo.json'), true);
        self::assertEqualsWithDelta(3338.10, QuestionnaireSci::ecartAffectation($r), 0.001);
        self::assertNotEmpty(QuestionnaireSci::erreurs($r));
        // Simulation de test uniquement, aucun changement sur le dossier réel.
        $r['affectation_report'] = 3338.10;
        $r['affectation_confirmee'] = 'Oui';
        $r['pieces_controlees'] = 'Oui';
        $r['validation_dossier'] = 'Oui';
        $r['total_bilan'] = 100;
        $r['balance_mode'] = 'Saisie manuelle';
        $r['mandats'][1]['fonction'] = 'Gérant';
        self::assertSame([], QuestionnaireSci::erreurs($r));
        $r['participations'][0]['titres'] = 3;
        self::assertNotEmpty(QuestionnaireSci::erreurs($r));
    }
}
