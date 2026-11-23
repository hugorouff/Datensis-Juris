<?php

namespace App\Service;

use App\Entity\MissionModele;

final class QuestionnaireCatalogue
{
    public static function champs(?MissionModele $modele): array
    {
        if (DossierCreation::actif($modele)) {
            return DossierCreation::champs($modele);
        }
        return ParcoursAnnuel::actif($modele) ? ParcoursAnnuel::champs($modele) : ($modele?->getQuestionnaire() ?? []);
    }
}
