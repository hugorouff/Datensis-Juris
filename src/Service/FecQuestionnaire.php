<?php
namespace App\Service;
/** Suggestions pour une nouvelle mission annuelle, à contrôler sur les comptes annuels. */
final class FecQuestionnaire
{
    public static function proposer(array $fec,array $champs): array
    {
        $i=$fec['indicateurs'];
        $r=['exercice_clos'=>$fec['cloture'],'resultat'=>$i['resultat_calcule']/100,'chiffre_affaires'=>$i['ventes_70']/100,'report_anterieur'=>$i['report_110_119']/100,'reserve_legale_avant'=>$i['reserve_legale_1061']/100,'autres_reserves_avant'=>$i['autres_reserves_106']/100];
        // Soldes comptables indicatifs, sans présumer une décision d’affectation.
        $salaires = 0;
        foreach ($fec['comptes'] ?? [] as $c) {
            if (str_starts_with((string) $c['compte'], '64')) { $salaires += $c['debit'] - $c['credit']; }
        }
        if (isset($fec['comptes'])) { $r['salaires_resultat'] = $salaires / 100; }
        // Ni le bilan certifié, ni la liasse fiscale, ni la distribuabilité ne sont déduits.
        return array_intersect_key($r,array_flip(array_column($champs,'name'))) + ['_fec_source'=>['cloture'=>$fec['cloture'],'sha256'=>$fec['sha256'],'indicateurs'=>$i,'debut'=>$fec['debut'] ?? null,'fin'=>$fec['fin'] ?? null]];
    }
}
