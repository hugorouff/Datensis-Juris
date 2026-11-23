<?php

namespace App\Service;

use App\Entity\Document;
use App\Entity\DocumentModele;
use App\Entity\Dossier;
use App\Entity\EntreeCabinet;
use Doctrine\ORM\EntityManagerInterface;

final class PreferencesCabinet
{
    public const DEFAUTS = [
        'entete'=>'', 'pied'=>'', 'word'=>true, 'html'=>false, 'presentation'=>'atelier',
        'police'=>'DejaVu Serif', 'taille'=>10, 'interligne'=>1.55, 'couleur'=>'#19675d',
        'logo'=>null, 'numerotation'=>null, 'presence_format'=>'portrait_compact', 'presence_couverture'=>false,
        'quitus_defaut'=>'', 'confidentialite_defaut'=>'', 'anonymisation_defaut'=>'',
        'expert_defaut'=>'', 'client_defaut'=>'', 'dossier_confidentiel_defaut'=>'', 'nommage'=>'',
    ];

    public function __construct(private readonly EntityManagerInterface $em) {}

    public function lire(): array
    {
        return array_replace(self::DEFAUTS, $this->em->getRepository(EntreeCabinet::class)->findOneBy(['rubrique'=>'preferences'], ['id'=>'DESC'])?->getDonnees() ?? []);
    }

    public function modelesNumerotes(): array
    {
        $choix = [];
        foreach ($this->em->getRepository(DocumentModele::class)->findBy([], ['code'=>'ASC']) as $m) {
            $choix[$m->getCode().' · '.preg_replace('/\{\{.*?\}\}/', 'personne concernée', $m->getTitre())] = $m->getCode();
        }
        foreach (json_decode(file_get_contents(dirname(__DIR__, 2).'/config/documents_creation.json'), true) as $def) {
            if (!in_array($def['modele'], $choix, true)) { $choix[$def['modele'].' · '.preg_replace('/\{\{.*?\}\}/', 'personne concernée', $def['titre'])] = $def['modele']; }
        }
        return $choix;
    }

    public function appliquerQuestionnaire(array $r): array
    {
        $p = $this->lire();
        foreach (['quitus'=>'quitus_defaut', 'confidentialite_maximale'=>'confidentialite_defaut', 'documents_anonymises'=>'anonymisation_defaut'] as $champ=>$cle) {
            if (!array_key_exists($champ, $r) && in_array($p[$cle], ['Oui','Non'], true)) { $r[$champ] = $p[$cle]; }
        }
        return $r;
    }

    public function appliquerDossier(Dossier $d): void
    {
        $p = $this->lire();
        foreach (['expert_defaut'=>'setExpertComptable', 'client_defaut'=>'setClientCabinet', 'dossier_confidentiel_defaut'=>'setConfidentiel'] as $cle=>$methode) {
            if (in_array($p[$cle], ['Oui','Non'], true)) { $d->$methode($p[$cle] === 'Oui'); }
        }
    }

    public function numeros(Document $doc): bool
    {
        $liste = $this->lire()['numerotation'];
        return $liste === null || in_array(explode(':', $doc->getCle())[0], (array) $liste, true);
    }
}
