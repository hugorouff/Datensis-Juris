<?php

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Dossier;
use App\Entity\Mission;
use App\Enum\MissionStatut;
use App\Enum\MissionType;
use App\Service\PointsAttention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PointsAttention $pointsAttention,
    ) {
    }

    #[Route('/', name: 'app_dashboard')]
    public function index(): Response
    {
        $missions = $this->em->getRepository(Mission::class);

        return $this->render('dashboard/index.html.twig', [
            'nbDossiers' => $this->em->getRepository(Dossier::class)->count([]),
            'nbACompleter' => $missions->count(['statut' => MissionStatut::A_COMPLETER]),
            'nbEnCours' => $missions->count(['statut' => MissionStatut::EN_COURS]),
            'nbRetard' => $this->pointsAttention->nbMissionsEnRetard(),
            'nbDocuments' => $this->em->getRepository(Document::class)->count([]),
            'dernieres' => $missions->findBy([], ['updatedAt' => 'DESC'], 8),
        ]);
    }

    #[Route('/tableau-de-bord/{slug}', name: 'app_section', requirements: ['slug' => '[a-z-]+'])]
    public function section(string $slug): Response
    {
        if ($slug === 'points-d-attention') {
            return $this->render('dashboard/points.html.twig', ['alertes' => $this->pointsAttention->all()]);
        }

        $repo = $this->em->getRepository(Mission::class);

        if ($slug === 'dernieres-missions') {
            $titre = 'Dernières missions';
            $missions = $repo->findBy([], ['updatedAt' => 'DESC'], 50);
        } else {
            $type = MissionType::fromSlug($slug) ?? throw $this->createNotFoundException();
            $titre = $type->label().'s';
            $missions = $repo->findBy(['type' => $type], ['updatedAt' => 'DESC'], 200);
        }

        return $this->render('dashboard/section.html.twig', ['titre' => $titre, 'missions' => $missions]);
    }
}
