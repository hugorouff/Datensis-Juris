<?php

namespace App\Service;

final class CadrageAnnuel
{
    /** Les valeurs absentes ne sont jamais assimilées à des zéros pour un contrôle. */
    public static function alertes(array $d): array
    {
        $alertes = [];
        foreach ([
            ['total_actif', 'total_passif', 'Le total actif diffère du total passif.'],
            ['total_bilan', 'total_liasse', 'Le total du bilan diffère du total de la liasse fiscale.'],
            ['salaires_resultat', 'salaires_paie', 'Le compte de résultat et le journal de paie présentent un écart.'],
            ['effectif', 'effectif_paie', 'L’effectif de la liasse diffère de celui de la paie.'],
        ] as [$a, $b, $message]) {
            if (isset($d[$a], $d[$b]) && abs((float) $d[$a] - (float) $d[$b]) > 0.01) {
                $alertes[] = $message;
            }
        }
        if (isset($d['resultat']) && (float) $d['resultat'] >= 0) {
            $disponible = (float) $d['resultat'] + (float) ($d['report_anterieur'] ?? 0) + (float) ($d['prelevement_reserves'] ?? 0);
            $affecte = (float) ($d['reserve_legale'] ?? 0) + (float) ($d['reserve_statutaire'] ?? 0) + (float) ($d['affectation_reserves'] ?? 0) + (float) ($d['dividendes'] ?? 0);
            if ($affecte > $disponible + 0.01) {
                $alertes[] = 'Les affectations dépassent le montant disponible saisi.';
            }
        }

        return $alertes;
    }
}
