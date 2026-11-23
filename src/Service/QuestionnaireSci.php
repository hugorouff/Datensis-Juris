<?php

namespace App\Service;

final class QuestionnaireSci
{
    public const CODE = 'approbation-comptes-sci-complet';

    public static function etapes(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 2).'/config/questionnaire_sci.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function champs(): array
    {
        return array_merge(...array_column(self::etapes(), 'fields'));
    }

    public static function erreurs(array $reponses): array
    {
        $erreurs = [];
        foreach (self::champs() as $champ) {
            $value = $reponses[$champ['name']] ?? null;
            if (($champ['required'] ?? false) && ($value === null || $value === '' || $value === [])) {
                $erreurs[] = $champ['label'].' : réponse requise.';
            }
            if (($champ['type'] ?? '') === 'lignes') {
                foreach ((array) $value as $index => $ligne) {
                    foreach ($champ['colonnes'] as $colonne) {
                        $v = $ligne[$colonne['name']] ?? null;
                        if (($colonne['required'] ?? false) && ($v === null || $v === '')) {
                            $erreurs[] = $champ['label'].' / ligne '.($index + 1).' : '.$colonne['label'].' requis.';
                        }
                    }
                }
            }
        }
        foreach (['affectation_confirmee', 'pieces_controlees', 'validation_dossier'] as $nom) {
            if (($reponses[$nom] ?? '') !== 'Oui') {
                $erreurs[] = 'La confirmation « '.$nom.' » doit être explicitement validée.';
            }
        }
        if (!preg_match('/^\d{9}$/', preg_replace('/\s+/', '', (string) ($reponses['siren'] ?? '')))) {
            $erreurs[] = 'Le numéro SIREN doit contenir 9 chiffres.';
        }
        $nombreExercices = ['Exactement 1 exercice' => 1, 'Exactement 2 exercices' => 2, 'Exactement 3 exercices' => 3, '4 exercices ou plus' => 4][$reponses['nombre_exercices'] ?? ''] ?? 1;
        foreach (array_slice(['exercice_clos', 'cloture_n1', 'cloture_n2', 'cloture_n3'], 0, $nombreExercices) as $cloture) {
            if (empty($reponses[$cloture])) {
                $erreurs[] = 'Renseignez la date de clôture : '.$cloture.'.';
            }
        }
        $dates = array_filter(array_map(static fn ($nom) => $reponses[$nom] ?? null, ['exercice_clos', 'cloture_n1', 'cloture_n2', 'cloture_n3']), static fn ($v) => $v !== null && $v !== '');
        $tries = $dates;
        rsort($tries);
        if ($dates !== $tries || count($dates) !== count(array_unique($dates))) {
            $erreurs[] = 'Les clôtures N à N−3 doivent être distinctes et classées de la plus récente à la plus ancienne.';
        }
        $totalTitres = array_sum(array_column((array) ($reponses['participations'] ?? []), 'titres'));
        if (isset($reponses['nombre_parts']) && abs($totalTitres - (float) $reponses['nombre_parts']) > 0.001) {
            $erreurs[] = 'Le total des titres des associés doit correspondre au nombre de parts de la société.';
        }
        foreach (['participations' => 'un associé', 'mandats' => 'un dirigeant'] as $cle => $label) {
            if (empty($reponses[$cle])) {
                $erreurs[] = 'Renseignez au moins '.$label.'.';
            }
        }
        if (($reponses['distribution'] ?? '') === 'Non' && (float) ($reponses['dividendes'] ?? 0) !== 0.0) {
            $erreurs[] = 'La réponse « pas de distribution » est incompatible avec des dividendes non nuls.';
        }
        if (isset($reponses['resultat'])) {
            $ecart = self::ecartAffectation($reponses);
            if (abs($ecart) > 0.01) {
                $erreurs[] = 'Affectation à équilibrer : '.number_format($ecart, 2, ',', ' ').' € restent à répartir (un montant négatif indique un dépassement).';
            }
        }

        return array_values(array_unique($erreurs));
    }

    public static function ecartAffectation(array $r): float
    {
        return (AffectationResultat::analyser($r)['ecart'] ?? 0) / 100;
    }
}
