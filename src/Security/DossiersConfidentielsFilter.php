<?php

namespace App\Security;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

final class DossiersConfidentielsFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $metadata, string $alias): string
    {
        $chemin = match ($metadata->getName()) {
            'App\Entity\Dossier' => 'p.id = '.$alias.'.id',
            'App\Entity\Mission','App\Entity\Acte' => 'p.id = '.$alias.'.dossier_id',
            'App\Entity\Document','App\Entity\Suivi','App\Entity\Evenement' => 'p.id IN (SELECT pm.dossier_id FROM mission pm WHERE pm.id = '.$alias.'.mission_id)',
            default => null,
        };
        if ($chemin === null) { return ''; }
        return 'EXISTS (SELECT 1 FROM dossier p WHERE '.$chemin.' AND (p.confidentiel IS NULL OR p.confidentiel = FALSE OR EXISTS (SELECT 1 FROM dossier_collaborateur pc WHERE pc.dossier_id = p.id AND pc.user_id = '.$this->getParameter('utilisateur').')))';
    }
}
