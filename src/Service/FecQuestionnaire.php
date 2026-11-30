<?php
namespace App\Service;

/** Propositions comptables en euros, à contrôler avant validation des actes. */
final class FecQuestionnaire
{
    public static function proposer(array $fec, array $champs): array
    {
        $i = $fec['indicateurs'];
        $r = ['exercice_clos'=>$fec['cloture'], 'date_cloture'=>$fec['cloture'],
            'resultat'=>$i['resultat_calcule']/100, 'chiffre_affaires'=>$i['ventes_70']/100,
            'report_anterieur'=>$i['report_110_119']/100, 'reserve_legale_avant'=>$i['reserve_legale_1061']/100,
            'autres_reserves_avant'=>$i['autres_reserves_106']/100,
            'theme_principal'=>'Approbation des comptes annuels',
            'capital_comptable'=>$i['capital_101']/100,'produits_total'=>$i['produits_7']/100,
            'charges_total'=>$i['charges_6']/100,'reserves_total'=>$i['reserves_106']/100,
            'resultat_compte_12'=>$i['resultat_120_129']/100,'dividendes_a_payer'=>$i['dividendes_457']/100,
            'comptes_courants_solde'=>$i['associes_455']/100,
            'premiere_ecriture'=>$fec['debut'] ?? null,'derniere_ecriture'=>$fec['fin'] ?? null];
        if (!empty($fec['ouverture_identifiee'])) { $r['date_ouverture'] = $fec['ouverture_identifiee']; }
        $comptes = $fec['comptes'] ?? [];
        $soldes = static function (array $prefixes) use ($comptes): int {
            $total = 0;
            foreach ($comptes as $c) {
                foreach ($prefixes as $p) {
                    if (str_starts_with((string) $c['compte'], $p)) { $total += $c['debit'] - $c['credit']; break; }
                }
            }
            return $total;
        };
        $supplement = [];
        if ($comptes !== []) {
            // Compte 641 = rémunérations du personnel, 645/646 = cotisations sociales.
            $r['salaires_resultat'] = $soldes(['64']) / 100;
            $r['salaires_seuls'] = $soldes(['641']) / 100;
            $r['cotisations_salariales'] = $soldes(['645','646']) / 100;
            $supplement = ['charges_personnel'=>$soldes(['64']), 'salaires'=>$soldes(['641']), 'cotisations_sociales'=>$soldes(['645','646']),
                'immobilisations_nettes'=>$soldes(['2']), 'amortissements_depreciations'=>-$soldes(['28','29']),
                'stocks_nets'=>$soldes(['3']), 'tresorerie_nette'=>$soldes(['5']), 'banque'=>$soldes(['512']),
                'caisse'=>$soldes(['53']), 'emprunts'=>-$soldes(['16']), 'impot_benefices'=>$soldes(['695']),
                'achats_nets'=>$soldes(['60']), 'services_exterieurs'=>$soldes(['61','62'])];
            $r += array_map(static fn(int $c): float => $c / 100, $supplement);
            $r['dettes'] = $r['creances'] = $r['comptes_courants'] = [];
            foreach ($comptes as $c) {
                $n = (string) $c['compte']; $s = $c['debit'] - $c['credit'];
                if (!$s) { continue; }
                $tiers = preg_match('/^(40|41|42|43|44|45|46)/', $n);
                if ($tiers || preg_match('/^(16|17)/', $n)) {
                    $r[$s < 0 ? 'dettes' : 'creances'][] = ['nom'=>'Compte '.$n,'montant'=>abs($s)/100];
                }
                if (str_starts_with($n,'455')) {
                    $r['comptes_courants'][] = ['nom'=>'Compte '.$n,'montant'=>abs($s)/100,'sens'=>$s < 0 ? 'Dette de la société' : 'Créance de la société'];
                }
            }
            // Évite des formulaires gigantesques et la troncature par max_input_vars.
            // La balance détaillée reste consultable dans l'onglet FEC du dossier.
            $r['dettes'] = self::limiterLignes($r['dettes'],30);
            $r['creances'] = self::limiterLignes($r['creances'],30);
            $r['comptes_courants'] = self::limiterLignes($r['comptes_courants'],20);
            // Balance indicative avant affectation, seulement si le résultat n'est pas déjà transféré en 12.
            // Aucun total de liasse ou bilan confirmé n'est déduit de ces soldes.
            $actif = 0; $passif = 0; $fonds = 0; $ambigue = false;
            foreach ($comptes as $c) {
                $n = (string) $c['compte']; $s = $c['debit'] - $c['credit'];
                if (!$s) { continue; }
                if (str_starts_with($n,'12') || !preg_match('/^[1-7]/',$n)) { $ambigue = true; break; }
                if (preg_match('/^(10|11|13|14)/',$n)) { $fonds -= $s; $passif -= $s; }
                elseif (preg_match('/^(2|3|49|59)/',$n)) { $actif += $s; }
                elseif (preg_match('/^[145]/',$n)) { if ($s > 0) { $actif += $s; } else { $passif -= $s; } }
            }
            if (!$ambigue && $actif >= 0 && $passif + $i['resultat_calcule'] === $actif) {
                $r['total_actif'] = $actif / 100;
                $r['total_passif'] = ($passif + $i['resultat_calcule']) / 100;
                $r['capitaux_propres'] = ($fonds + $i['resultat_calcule']) / 100;
                $supplement += ['actif_indicatif'=>$actif,'passif_indicatif'=>$passif+$i['resultat_calcule'],'capitaux_propres_indicatifs'=>$fonds+$i['resultat_calcule']];
            }
            // Après clôture des comptes 6/7, un résultat nul calculé sur les mouvements n'est pas fiable.
            if ($soldes(['12']) !== 0 && $i['produits_7'] === 0 && $i['charges_6'] === 0) {
                unset($r['resultat'], $r['chiffre_affaires'], $r['salaires_resultat'], $r['salaires_seuls'], $r['cotisations_salariales'], $r['produits_total'], $r['charges_total']);
                foreach (['charges_personnel','salaires','cotisations_sociales','impot_benefices','achats_nets','services_exterieurs'] as $k) { unset($r[$k],$supplement[$k]); }
            }
        }
        $public = $fec['identite_publique'] ?? [];
        foreach (['denomination'=>'raison_sociale','raison_sociale'=>'raison_sociale','denomination_sociale'=>'raison_sociale','nom_societe'=>'raison_sociale','forme'=>'forme_juridique','forme_juridique'=>'forme_juridique','adresse'=>'adresse','adresse_siege'=>'adresse','code_postal'=>'code_postal','ville'=>'ville','representant_legal'=>'representant_legal','siret'=>'siret','ape'=>'ape','code_ape'=>'ape','naf'=>'ape','date_creation'=>'date_creation'] as $champ=>$cle) {
            if (!empty($public[$cle])) { $r[$champ] = $public[$cle]; }
        }
        if (!empty($public['mandats'])) { $r['mandats'] = $public['mandats']; }
        $r['observations_cadrage'] = 'Préremplissage indicatif issu du FEC clôturé le '.$fec['cloture'].'. Les soldes, la période et les agrégats doivent être rapprochés des comptes annuels. Les tiers non identifiés restent à compléter ; les listes longues sont regroupées et la balance détaillée reste dans Import FEC. Les mandats publics éventuellement repris décrivent le registre consulté, pas nécessairement la situation historique à la clôture.';
        $r['pieces_attendues'] = [['nom'=>'Synthèse FEC N (fichier original non conservé)','categorie'=>'FEC N','statut'=>'À contrôler','notes'=>'Contrôles structurels réalisés lors de l’import.']];
        // Respect des types et des choix de chaque modèle, y compris les modèles personnalisés.
        $out = [];
        foreach ($champs as $c) {
            $n = $c['name'] ?? '';
            if (!isset($r[$n])) { continue; }
            $v = $r[$n]; $type = $c['type'] ?? 'text';
            if (in_array($type, ['personne','personnes'],true)) { continue; }
            if ($type === 'choice' && !in_array($v, $c['choices'] ?? [], true)) { continue; }
            if ($type === 'lignes') {
                if (!is_array($v) || $v === []) { continue; }
                $v = array_map(static fn(array $ligne): array => array_intersect_key($ligne,array_flip(array_column($c['colonnes'] ?? [],'name'))),$v);
            } elseif (is_array($v)) { continue; }
            if ($type === 'number' && !is_numeric($v)) { continue; }
            $out[$n] = $v;
        }
        return $out + ['_fec_source'=>['cloture'=>$fec['cloture'],'sha256'=>$fec['sha256'],'indicateurs'=>$i + $supplement,'debut'=>$fec['debut'] ?? null,'fin'=>$fec['fin'] ?? null,'identite_publique'=>$public]];
    }

    private static function limiterLignes(array $lignes, int $max): array
    {
        if (count($lignes) <= $max) { return $lignes; }
        $groupes = [];
        foreach ($lignes as $ligne) {
            $prefixe = substr($ligne['nom'],strlen('Compte '),3);
            $sens = $ligne['sens'] ?? '';
            $cle = $prefixe.'|'.$sens;
            if (!isset($groupes[$cle])) {
                $groupes[$cle] = ['nom'=>'Comptes '.$prefixe.' — total regroupé','montant'=>0];
                if ($sens !== '') { $groupes[$cle]['sens'] = $sens; }
            }
            $groupes[$cle]['montant'] += $ligne['montant'];
        }
        $groupes = array_values($groupes);
        if (count($groupes) <= $max) { return $groupes; }
        $principaux = array_slice($groupes,0,$max-2);
        $reste = [];
        foreach (array_slice($groupes,$max-2) as $ligne) {
            $sens = $ligne['sens'] ?? '';
            if (!isset($reste[$sens])) { $reste[$sens] = ['nom'=>'Autres comptes — détail dans Import FEC','montant'=>0] + ($sens === '' ? [] : ['sens'=>$sens]); }
            $reste[$sens]['montant'] += $ligne['montant'];
        }
        return array_merge($principaux,array_values($reste));
    }

}
