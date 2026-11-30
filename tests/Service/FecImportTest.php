<?php
namespace App\Tests\Service;
use App\Service\FecImport;
use App\Service\FecQuestionnaire;
use PHPUnit\Framework\TestCase;
final class FecImportTest extends TestCase
{
    public function testSyntheseEtPreparationQuestionnaire(): void
    {
        $p=tempnam(sys_get_temp_dir(),'fec');
        $header='JournalCode|JournalLib|EcritureNum|EcritureDate|CompteNum|CompteLib|CompAuxNum|CompAuxLib|PieceRef|PieceDate|EcritureLib|Debit|Credit|EcritureLet|DateLet|ValidDate|Montantdevise|Idevise';
        $rows=[];
        foreach ([['512','1000','0'],['101','0','1000'],['512','500','0'],['706','0','500'],['606','100','0'],['512','0','100'],['1061','0','20'],['512','20','0']] as $i=>$c) {
            $rows[]=implode('|',['OD','Divers',(string)($i+1),'20260102',$c[0],'Compte','','','P','20260102','Test',$c[1],$c[2],'','','20260102','','']);
        }
        file_put_contents($p,$header."\n".implode("\n",$rows));
        try {
            $r=(new FecImport())->analyser($p,'123456789FEC20261231.txt','123456789');
            self::assertSame(40000,$r['indicateurs']['resultat_calcule']);
            self::assertSame(100000,$r['indicateurs']['capital_101']);
            self::assertSame(2000,$r['indicateurs']['reserve_legale_1061']);
            $q=FecQuestionnaire::proposer($r,[['name'=>'resultat'],['name'=>'exercice_clos'],['name'=>'capital']]);
            self::assertEquals(400,$q['resultat']); self::assertSame('2026-12-31',$q['exercice_clos']); self::assertArrayNotHasKey('capital',$q);
            $this->expectException(\InvalidArgumentException::class);
            (new FecImport())->analyser($p,'123456789FEC20261231.txt','987654321');
        } finally { unlink($p); }
    }
}
