<?php

namespace App\Service;

use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Enum\MissionType;

/** Le parcours commun enrichit les missions existantes sans changer leur modèle ni leurs réponses. */
final class ParcoursAnnuel
{
    public static function actif(?MissionModele $modele): bool
    {
        return $modele !== null && ($modele->getCategorie() === MissionType::JURIDIQUE_ANNUEL || str_starts_with($modele->getCode(), 'approbation-comptes'));
    }

    public static function etapes(?MissionModele $modele): array
    {
        if (!self::actif($modele)) {
            return [];
        }
        $etapes = QuestionnaireSci::etapes();
        $index = [];
        foreach ($etapes as $i => &$etape) {
            $etape['fields'] = array_map(static function (array $f) use (&$index, $i): array {
                $index[$f['name']] = $i;
                unset($f['section']);
                return $f;
            }, $etape['fields']);
        }
        unset($etape);
        $classement = [
            'date_decision' => 7, 'date_ag' => 7, 'lieu' => 7, 'president_assemblee' => 7,
            'associes' => 4, 'associe_unique' => 4, 'dirigeant' => 5,
            'affectation' => 15, 'bail' => 13, 'mandataire' => 19,
            'remuneration_president' => 10, 'cotisations_obligatoires' => 10, 'cotisations_facultatives' => 10,
            'pouvoirs_complement' => 18, 'ordre_jour_complement' => 18,
            'date_ouverture' => 1, 'salaires_seuls' => 8, 'cotisations_salariales' => 8,
            'avantages' => 8, 'dettes' => 8, 'creances' => 8, 'autres_conventions' => 14,
        ];
        foreach ($modele->getQuestionnaire() as $champ) {
            if (empty($champ['name'])) {
                continue;
            }
            $nom = $champ['name'];
            $i = $index[$nom] ?? $classement[$nom] ?? 0;
            unset($champ['section']);
            $remplace = false;
            foreach ($etapes[$i]['fields'] as &$existant) {
                if ($existant['name'] !== $nom) {
                    continue;
                }
                if (($existant['type'] ?? '') === 'lignes' && ($champ['type'] ?? '') === 'lignes') {
                    $colonnes = $champ['colonnes'] ?? [];
                    $noms = array_column($colonnes, 'name');
                    foreach ($existant['colonnes'] as $colonne) {
                        if (!in_array($colonne['name'], $noms, true)) {
                            $colonnes[] = $colonne;
                        }
                    }
                    $champ['colonnes'] = $colonnes;
                }
                $existant = array_replace($existant, $champ);
                $remplace = true;
                break;
            }
            unset($existant);
            if (!$remplace) {
                $etapes[$i]['fields'][] = $champ;
            }
        }
        // Champs communs supplémentaires : le moteur de documents les reçoit aussi dans d.*.
        $ajouts = [
            1 => ['premiere_ecriture'=>['Première écriture constatée','date'],'derniere_ecriture'=>['Dernière écriture constatée','date']],
            2 => ['siret'=>['SIRET','text'],'code_ape'=>['Code APE / NAF','text'],'date_creation'=>['Date de création déclarée au registre','date']],
            8 => [
                'capital_comptable'=>['Capital comptabilisé (101) (€)','number'],
                'produits_total'=>['Produits nets (7) (€)','number'],'charges_total'=>['Charges nettes (6) (€)','number'],
                'reserves_total'=>['Réserves comptabilisées (106) (€)','number'],'resultat_compte_12'=>['Solde des comptes de résultat (12) (€)','number'],
                'dividendes_a_payer'=>['Dividendes déjà comptabilisés à payer (457) (€)','number'],
                'comptes_courants_solde'=>['Solde créditeur net des comptes courants (455) (€)','number'],
                'immobilisations_nettes'=>['Immobilisations nettes indicatives (€)','number'],'amortissements_depreciations'=>['Amortissements et dépréciations des immobilisations (€)','number'],
                'stocks_nets'=>['Stocks nets indicatifs (€)','number'],'tresorerie_nette'=>['Solde net de classe 5 (€)','number'],
                'banque'=>['Solde net des banques (512) (€)','number'],'caisse'=>['Caisse (53) (€)','number'],
                'emprunts'=>['Emprunts et dettes assimilées (16) (€)','number'],'impot_benefices'=>['Impôt sur les bénéfices comptabilisé (695) (€)','number'],
                'achats_nets'=>['Achats nets (60) (€)','number'],'services_exterieurs'=>['Services extérieurs (61/62) (€)','number'],
            ],
        ];
        $existants = array_column(array_merge(...array_column($etapes,'fields')),'name');
        foreach ($ajouts as $i=>$champs) {
            foreach ($champs as $nom=>[$label,$type]) {
                if (!in_array($nom,$existants,true)) { $etapes[$i]['fields'][] = ['name'=>$nom,'label'=>$label,'type'=>$type,'required'=>false,'aide'=>'Proposition issue du FEC ou du registre, à contrôler.']; }
            }
        }
        foreach ($etapes as &$etape) {
            $etape['fields'][0]['section'] = $etape['title'];
        }
        unset($etape);
        return $etapes;
    }

    public static function champs(?MissionModele $modele): array
    {
        return array_merge(...array_column(self::etapes($modele), 'fields'));
    }

    public static function preRemplir(Mission $mission): array
    {
        $r = $mission->getReponses();
        $d = $mission->getDossier();
        if (!$d) {
            return $r;
        }
        $connues = ['denomination' => $d->getRaisonSociale(), 'forme' => $d->getFormeJuridique(), 'siren' => $d->getSiren(), 'capital' => $d->getCapital(), 'adresse' => $d->getAdresse(), 'code_postal' => $d->getCodePostal(), 'ville' => $d->getVille(), 'greffe' => $d->getGreffe()];
        foreach ($connues as $nom => $valeur) {
            if (!array_key_exists($nom, $r) && $valeur !== null && $valeur !== '') {
                $r[$nom] = $valeur;
            }
        }
        return $r;
    }

    public static function progression(array $etapes, array $r): array
    {
        $etat = [];
        $vues = (array) ($r['_etapes_vues'] ?? []);
        foreach ($etapes as $i => $etape) {
            $requis = array_filter($etape['fields'], static fn ($f) => $f['required'] ?? false);
            $remplis = array_filter($requis, static fn ($f) => isset($r[$f['name']]) && $r[$f['name']] !== '' && $r[$f['name']] !== []);
            $etat[] = count($requis) > 0 ? count($remplis) === count($requis) : in_array($i, $vues, true);
        }
        return ['pourcentage' => (int) floor(count(array_filter($etat)) / max(1, count($etat)) * 100), 'etapes' => $etat];
    }
}
