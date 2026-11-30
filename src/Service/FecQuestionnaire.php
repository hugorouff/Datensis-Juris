<?php
namespace App\Service;
/** Suggestions pour une nouvelle mission annuelle, à contrôler sur les comptes annuels. */
final class FecQuestionnaire
{
    public static function proposer(array $fec,array $champs): array
    {
        $i=$fec['indicateurs'];
        $r=['exercice_clos'=>$fec['cloture'],'resultat'=>$i['resultat_calcule']/100,'chiffre_affaires'=>$i['ventes_70']/100,'report_anterieur'=>$i['report_110_119']/100,'reserve_legale_avant'=>$i['reserve_legale_1061']/100,'autres_reserves_avant'=>$i['autres_reserves_106']/100];
        // Ni le capital légal, ni le bilan certifié, ni la distribuabilité ne sont déduits.
        return array_intersect_key($r,array_flip(array_column($champs,'name'))) + ['_fec_source'=>['cloture'=>$fec['cloture'],'sha256'=>$fec['sha256']]];
    }
}
