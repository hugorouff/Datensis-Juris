<?php

namespace App\Service;

use App\Entity\Dossier;
use App\Enum\MissionStatut;
use App\Enum\MissionType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Premier "moteur d'audit" : calcule les alertes affichées sur le tableau de bord.
 * Pour ajouter une règle, ajoutez un bloc dans all().
 */
final class PointsAttention
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<array{niveau: string, message: string, dossier: Dossier}> */
    public function all(): array
    {
        /** @var list<Dossier> $dossiers */
        $dossiers = $this->em->createQuery(
            'SELECT d, m FROM App\Entity\Dossier d LEFT JOIN d.missions m ORDER BY d.raisonSociale ASC'
        )->getResult();

        $alertes = [];
        $unAnAvant = new \DateTimeImmutable('-12 months');
        $quinzeJours = new \DateTimeImmutable('-15 days');

        foreach ($dossiers as $d) {
            $aUneMissionAnnuelleRecente = false;

            foreach ($d->getMissions() as $m) {
                if ($m->isEnRetard()) {
                    $alertes[] = [
                        'niveau' => 'danger',
                        'message' => sprintf('Mission en retard : « %s » (échéance le %s)', $m->getTitre(), $m->getEcheance()?->format('d/m/Y')),
                        'dossier' => $d,
                    ];
                }
                if ($m->getStatut() === MissionStatut::A_COMPLETER && $m->getCreatedAt() < $quinzeJours) {
                    $alertes[] = [
                        'niveau' => 'warning',
                        'message' => sprintf('Questionnaire non complété depuis plus de 15 jours : « %s »', $m->getTitre()),
                        'dossier' => $d,
                    ];
                }
                if ($m->getType() === MissionType::JURIDIQUE_ANNUEL && $m->getStatut() !== MissionStatut::ANNULEE && $m->getCreatedAt() >= $unAnAvant) {
                    $aUneMissionAnnuelleRecente = true;
                }
            }

            if (!$d->getSiren()) {
                $alertes[] = ['niveau' => 'warning', 'message' => 'SIREN non renseigné', 'dossier' => $d];
            }
            if (!$d->getRepresentantLegal()) {
                $alertes[] = ['niveau' => 'warning', 'message' => 'Représentant légal non renseigné', 'dossier' => $d];
            }
            if ($d->getDateCloture() && !$aUneMissionAnnuelleRecente) {
                $alertes[] = ['niveau' => 'warning', 'message' => 'Aucune mission « juridique annuel » sur les 12 derniers mois', 'dossier' => $d];
            }
        }

        usort($alertes, static fn (array $a, array $b) => ($a['niveau'] !== 'danger') <=> ($b['niveau'] !== 'danger'));

        return $alertes;
    }

    public function count(): int
    {
        return count($this->all());
    }

    /** Nombre de missions non closes en retard (cartes du tableau de bord). */
    public function nbMissionsEnRetard(): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(m.id) FROM App\Entity\Mission m WHERE m.echeance < :today AND m.statut NOT IN (:clos)'
        )
            ->setParameter('today', new \DateTimeImmutable('today'))
            ->setParameter('clos', [MissionStatut::TERMINEE->value, MissionStatut::ANNULEE->value])
            ->getSingleScalarResult();
    }
}
