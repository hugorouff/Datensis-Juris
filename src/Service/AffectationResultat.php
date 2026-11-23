<?php

namespace App\Service;

/** Simulation arithmétique en centimes. Elle ne détermine pas la distribuabilité juridique. */
final class AffectationResultat
{
    public const VENTILATION = ['reserves_vers_report', 'reserves_vers_contractuelles', 'reserves_vers_reglementees', 'reserves_vers_legale', 'reserves_vers_dividendes'];

    public static function centimes(mixed $valeur): ?int
    {
        if ($valeur === null || $valeur === '') { return null; }
        $texte = is_float($valeur) ? number_format($valeur, 2, '.', '') : (string) $valeur;
        $texte = preg_replace('/[\s\x{00a0}\x{202f}]/u', '', $texte);
        $texte = str_replace(',', '.', $texte);
        if (!preg_match('/^([+-]?)(\d{1,12})(?:\.(\d{1,2}))?$/', $texte, $m)) { return null; }
        return (($m[1] ?? '') === '-' ? -1 : 1) * ((int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0'));
    }

    public static function analyser(array $r): array
    {
        $montant = static fn (string $nom): int => self::centimes($r[$nom] ?? null) ?? 0;
        $resultat = self::centimes($r['resultat'] ?? null);
        $autres = self::centimes($r['autres_reserves_avant'] ?? null);
        $report = self::centimes($r['report_anterieur'] ?? null);
        $capital = self::centimes($r['capital'] ?? null);
        $reserveAvant = self::centimes($r['reserve_legale_avant'] ?? null);
        $forme = strtoupper(trim((string) ($r['forme'] ?? '')));
        $civile = in_array($forme, ['SCI', 'SOCIÉTÉ CIVILE', 'SOCIETE CIVILE'], true);
        $commerciale = in_array($forme, ['SAS', 'SASU', 'SARL', 'EURL', 'SA', 'SCA'], true);
        $ventilation = array_sum(array_map($montant, self::VENTILATION));
        $ancienne = $montant('prelevement_reserves');
        $detailReserve = $ventilation !== 0;
        $prelevement = $detailReserve ? $ventilation : $ancienne;
        $dividendes = $montant('dividendes');
        $divReserves = $detailReserve ? $montant('reserves_vers_dividendes') : 0;
        $reserveLegale = $montant('reserve_legale');
        $prelevementReport = $montant('prelevement_report');
        $divResultat = $dividendes - $divReserves - $prelevementReport;
        $reparti = $reserveLegale + $montant('affectation_report') + $montant('affectation_reserves') + $montant('reserve_statutaire') + $montant('reserve_reglementee') + $divResultat;
        $ecart = $resultat === null ? null : $resultat - $reparti + ($detailReserve ? 0 : $ancienne);
        $enveloppe = $resultat === null || $autres === null ? null : max(0, $resultat + $autres + ($report ?? 0) - max(0, $reserveLegale) - max(0, $montant('reserve_statutaire')) - max(0, $montant('reserve_reglementee')));
        $plafondSaisi = self::centimes($r['plafond_tresorerie'] ?? null);
        $prudent = $enveloppe !== null && $plafondSaisi !== null ? max(0, min($enveloppe, $plafondSaisi)) : null;
        $taux = self::centimes($r['taux_prelevement'] ?? null);
        $origineTaux = $taux === null ? 'À préciser' : 'Hypothèse saisie par le cabinet';
        if ($taux === null && !empty($r['date_paiement_dividendes'])) {
            $annee = substr((string) $r['date_paiement_dividendes'], 0, 4);
            if ($annee === '2025' || $annee === '2026') {
                $taux = $annee === '2025' ? 3000 : 3140;
                $origineTaux = 'Hypothèse générale PFU '.$annee.' ; situation des bénéficiaires à vérifier';
            }
        }
        $net = static fn (?int $brut): ?int => $brut !== null && $brut >= 0 && $taux !== null && $taux >= 0 && $taux <= 10000 ? (int) round($brut * (10000 - $taux) / 10000) : null;
        $minimum = null;
        if ($commerciale && $resultat !== null && $capital !== null && $reserveAvant !== null && $report !== null) {
            $minimum = max(0, min(intdiv(max(0, $resultat + min(0, $report ?? 0)) + 19, 20), intdiv($capital + 9, 10) - $reserveAvant));
        }
        $erreurs = [];
        if ($resultat === null) { $erreurs[] = 'Renseignez le résultat net de l’exercice pour contrôler son affectation.'; }
        if ($autres === null) { $erreurs[] = 'Renseignez le solde des autres réserves, y compris zéro si le compte est nul.'; }
        if (!in_array($r['dotation_mode'] ?? '', ['Montant libre', 'Aucune dotation'], true)) { $erreurs[] = 'Choisissez le mode de dotation de la réserve légale.'; }
        if (($r['dotation_mode'] ?? '') === 'Aucune dotation' && $reserveLegale !== 0) { $erreurs[] = 'Aucune dotation est choisie mais un montant de réserve légale est saisi.'; }
        if ($commerciale && ($capital === null || $reserveAvant === null || $report === null)) { $erreurs[] = 'Pour contrôler la réserve légale, renseignez le capital, le report antérieur et la réserve légale existante, y compris leurs soldes nuls.'; }
        if ($minimum !== null && $reserveLegale < $minimum) { $erreurs[] = 'La dotation saisie est inférieure au minimum indicatif calculé selon les données disponibles.'; }
        if (!in_array($r['distribution'] ?? '', ['Oui', 'Non'], true)) { $erreurs[] = 'Précisez si une distribution de dividendes est envisagée.'; }
        if (($r['distribution'] ?? '') === 'Non' && $dividendes !== 0) { $erreurs[] = 'La réponse Non à la distribution est incompatible avec un dividende non nul.'; }
        if (($r['distribution'] ?? '') === 'Oui' && $dividendes <= 0) { $erreurs[] = 'Renseignez le montant brut total des dividendes envisagés.'; }
        if (!in_array($r['mouvement_reserves'] ?? '', ['Oui', 'Non'], true)) { $erreurs[] = 'Précisez si les autres réserves doivent être mouvementées.'; }
        if (($r['mouvement_reserves'] ?? '') === 'Non' && $prelevement !== 0) { $erreurs[] = 'Un mouvement de réserves est saisi alors que la réponse est Non.'; }
        if (($r['mouvement_reserves'] ?? '') === 'Oui' && !$detailReserve && $ancienne > 0) { $erreurs[] = 'Ventilez le prélèvement antérieur sur réserves dans les destinations détaillées.'; }
        if ($autres !== null && $prelevement > max(0, $autres)) { $erreurs[] = 'Les mouvements dépassent les autres réserves disponibles avant affectation.'; }
        if ($prelevementReport > max(0, $report ?? 0)) { $erreurs[] = 'Le financement prélevé sur le report bénéficiaire dépasse le solde antérieur renseigné.'; }
        if ($divReserves + $prelevementReport > $dividendes) { $erreurs[] = 'Les parts de dividendes financées par les réserves et le report dépassent le dividende brut total.'; }
        if ($enveloppe !== null && $dividendes > $enveloppe) { $erreurs[] = 'Le dividende dépasse l’enveloppe arithmétique calculée.'; }
        if ($prudent !== null && $dividendes > $prudent) { $erreurs[] = 'Le dividende dépasse le plafond de trésorerie retenu.'; }
        if ($taux !== null && ($taux < 0 || $taux > 10000)) { $erreurs[] = 'Le taux d’hypothèse doit être compris entre 0 et 100 %.'; }
        foreach (array_merge(['reserve_legale','dividendes','affectation_reserves','reserve_statutaire','reserve_reglementee','prelevement_reserves','plafond_tresorerie','prelevement_report'], self::VENTILATION) as $nom) {
            if ($montant($nom) < 0) { $erreurs[] = 'Le montant « '.$nom.' » ne peut pas être négatif.'; }
        }
        if ($resultat !== null && $resultat >= 0 && $montant('affectation_report') < 0) { $erreurs[] = 'L’affectation du bénéfice au report à nouveau ne peut pas être négative.'; }
        if ($ecart !== null && $ecart !== 0) { $erreurs[] = 'Ventilez entièrement le résultat : '.number_format($ecart / 100, 2, ',', ' ').' € restent à répartir (négatif : dépassement).'; }
        return [
            'resultat' => $resultat, 'autres_reserves' => $autres, 'report_anterieur' => $report,
            'civile' => $civile, 'commerciale' => $commerciale, 'minimum_legal_indicatif' => $minimum,
            'enveloppe' => $enveloppe, 'plafond_prudent' => $prudent, 'taux' => $taux, 'origine_taux' => $origineTaux,
            'net_enveloppe' => $net($enveloppe), 'net_prudent' => $net($prudent), 'net_dividendes' => $net($dividendes),
            'ecart' => $ecart, 'dividendes_resultat' => $divResultat, 'prelevement' => $prelevement,
            'reserve_apres' => $autres === null ? null : $autres - $prelevement + $montant('affectation_reserves'),
            'report_apres' => ($report ?? 0) - $prelevementReport + $montant('affectation_report') + ($detailReserve ? $montant('reserves_vers_report') : 0),
            'reserve_legale_totale' => $reserveLegale + ($detailReserve ? $montant('reserves_vers_legale') : 0),
            'contractuelles_totales' => $montant('reserve_statutaire') + ($detailReserve ? $montant('reserves_vers_contractuelles') : 0),
            'reglementees_totales' => $montant('reserve_reglementee') + ($detailReserve ? $montant('reserves_vers_reglementees') : 0),
            'erreurs' => array_values(array_unique($erreurs)), 'valide' => $erreurs === [],
            'note' => 'Simulation sur les montants renseignés, avant validation des statuts, des pertes, des réserves indisponibles, des capitaux propres, du BFR et des contraintes de trésorerie. Le net est une hypothèse uniforme hors situations particulières des bénéficiaires.',
        ];
    }
}
