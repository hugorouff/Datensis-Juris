<?php

namespace App\Tests\Service;

use App\Service\TypographieDocument;
use App\Twig\AppExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TypographieDocumentTest extends KernelTestCase
{
    public function testMontantsUnitesEtAttributsPreserves(): void
    {
        $html = TypographieDocument::montantsInsecables('<html><body><p data-source="3 338,10 €">3 338,10 € ; -1 200,00 € ; 31,40 % ; exercice 2025.</p><table><tr><td>7 178,41 €</td><td>884102872</td></tr></table></body></html>');
        $dom = new \DOMDocument();
        $dom->loadHTML($html);
        self::assertStringContainsString("3\u{00a0}338,10\u{00a0}€", $dom->textContent);
        self::assertStringContainsString("-1\u{00a0}200,00\u{00a0}€", $dom->textContent);
        self::assertStringContainsString("31,40\u{00a0}%", $dom->textContent);
        self::assertStringContainsString('exercice 2025.', $dom->textContent);
        self::assertSame('3 338,10 €', $dom->getElementsByTagName('p')[0]->getAttribute('data-source'));
        self::assertSame('pdf-numeric', $dom->getElementsByTagName('td')[0]->getAttribute('class'));
        self::assertSame('', $dom->getElementsByTagName('td')[1]->getAttribute('class'));
    }

    public function testSyntheseDistinctionMontantNulNombreEtDate(): void
    {
        self::bootKernel();
        $extension = static::getContainer()->get(AppExtension::class);
        $montant = ['type'=>'number', 'label'=>'Montant (€)'];
        self::assertSame('0,00 €', $extension->valeurQuestionnaire(0, $montant));
        self::assertSame('-1 200,50 €', $extension->valeurQuestionnaire('-1200.5', $montant));
        self::assertSame('Non renseigné', $extension->valeurQuestionnaire(null, $montant));
        self::assertSame('120', $extension->valeurQuestionnaire(120, ['type'=>'number','label'=>'Titres']));
        self::assertSame('31/12/2024', $extension->valeurQuestionnaire('2024-12-31', ['type'=>'date']));
    }
}
