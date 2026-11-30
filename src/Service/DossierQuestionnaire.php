<?php
namespace App\Service;
use App\Entity\Dossier;

/** Préremplissage commun, sans écrasement des réponses saisies. */
final class DossierQuestionnaire
{
    public static function proposer(?Dossier $d, array $champs, array $reponses = []): array
    {
        if (!$d) { return $reponses; }
        $connues = ['denomination'=>$d->getRaisonSociale(),'raison_sociale'=>$d->getRaisonSociale(),'forme'=>$d->getFormeJuridique(),'forme_juridique'=>$d->getFormeJuridique(),'siren'=>$d->getSiren(),'capital'=>$d->getCapital(),'adresse'=>$d->getAdresse(),'code_postal'=>$d->getCodePostal(),'ville'=>$d->getVille(),'greffe'=>$d->getGreffe(),'representant_legal'=>$d->getRepresentantLegal()];
        $connues += ['denomination_sociale'=>$d->getRaisonSociale(),'nom_societe'=>$d->getRaisonSociale(),'capital_social'=>$d->getCapital(),'adresse_siege'=>$d->getAdresse(),'siege_social'=>implode(', ',array_filter([$d->getAdresse(),trim(($d->getCodePostal() ?? '').' '.($d->getVille() ?? ''))])),'commune'=>$d->getVille()];
        foreach ($champs as $c) {
            $n = $c['name'] ?? '';
            if (array_key_exists($n,$reponses) || !isset($connues[$n]) || $connues[$n] === '' || in_array($c['type'] ?? '', ['personne','personnes','lignes'],true)) { continue; }
            if (($c['type'] ?? '') === 'choice' && !in_array($connues[$n], $c['choices'] ?? [], true)) { continue; }
            $reponses[$n] = $connues[$n];
        }
        return $reponses;
    }
}
