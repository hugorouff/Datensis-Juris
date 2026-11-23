<?php

namespace App\Service;

use App\Entity\DocumentModele;
use App\Entity\MissionModele;

final class DossierCreation
{
    public static function actif(?MissionModele $m): bool
    {
        return $m !== null && in_array($m->getCode(), ['statuts-constitutifs', 'creation-entreprise'], true);
    }

    public static function documents(MissionModele $modele): array
    {
        $defs = json_decode(file_get_contents(dirname(__DIR__, 2).'/config/documents_creation.json'), true, 512, JSON_THROW_ON_ERROR);
        $codes = array_column($defs, 'modele');
        foreach ($modele->getDocuments() as $def) {
            if (!in_array($def['modele'] ?? '', $codes, true)) {
                $defs[] = $def;
            }
        }
        return $defs;
    }

    public static function modele(string $code): ?DocumentModele
    {
        $defs = json_decode(file_get_contents(dirname(__DIR__, 2).'/config/documents_creation.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($defs as $def) {
            if ($def['modele'] === $code) {
                return (new DocumentModele())->setCode($code)->setTitre($def['titre'])->setDescription('Document de création · contenu prérempli à vérifier avant signature.')->setContenu(file_get_contents(dirname(__DIR__, 2).'/templates/creation/'.$code.'.twig'));
            }
        }
        return null;
    }

    public static function champs(MissionModele $modele): array
    {
        $champs = $modele->getQuestionnaire();
        foreach ($champs as &$champ) {
            if ($champ['name'] === 'forme' && isset($champ['choices']) && !in_array('SCI', $champ['choices'], true)) {
                $champ['choices'][] = 'SCI';
            }
        }
        unset($champ);
        $ajouts = json_decode(file_get_contents(dirname(__DIR__, 2).'/config/questionnaire_creation.json'), true, 512, JSON_THROW_ON_ERROR);
        $noms = array_column($champs, 'name');
        foreach ($ajouts as $f) {
            if (!in_array($f['name'], $noms, true)) {
                $champs[] = $f;
            }
        }
        return $champs;
    }

    public static function publicContexte(array $vars): array
    {
        foreach (['associes', 'dirigeants_creation'] as $nom) {
            foreach ($vars['d'][$nom] ?? [] as $i => $personne) {
                $vars['d'][$nom][$i] = ['id' => $personne['id'] ?? $i, 'nom_complet' => 'Personne '.($i + 1), 'adresse' => '[Domicile personnel occulté]'];
            }
        }
        if (!empty($vars['d']['dirigeant'])) {
            $vars['d']['dirigeant'] = ['nom_complet' => 'Dirigeant', 'adresse' => '[Domicile personnel occulté]'];
        }
        $vars['dossier']['representant_legal'] = 'Représentant habilité';
        return $vars;
    }

    /** Dernier contrôle sur les données personnelles connues, y compris dans les champs libres. */
    public static function occulter(string $html, array $contexte): string
    {
        $valeurs = [];
        foreach (array_merge($contexte['d']['associes'] ?? [], $contexte['d']['dirigeants_creation'] ?? []) as $p) {
            foreach (['nom_complet','prenom','nom','adresse','email','date_naissance','lieu_naissance','conjoint','pere','mere'] as $cle) {
                $v = trim((string) ($p[$cle] ?? ''));
                if (mb_strlen($v) >= 4) {
                    $valeurs[] = $v;
                    $valeurs[] = htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                }
            }
        }
        usort($valeurs, static fn ($a, $b) => strlen($b) <=> strlen($a));
        return str_replace(array_unique($valeurs), '[Donnée personnelle occultée]', $html);
    }
}
