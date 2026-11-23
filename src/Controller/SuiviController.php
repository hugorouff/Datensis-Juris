<?php

namespace App\Controller;

use App\Entity\Suivi;
use App\Service\Chronologie;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

class SuiviController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Chronologie $chronologie,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    #[Route('/suivis/{id}/statut', name: 'app_suivi_statut', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function statut(Request $request, Suivi $suivi): Response
    {
        $statut = (string) $request->request->get('statut');

        if (isset($suivi->getType()->statuts()[$statut]) && $this->isCsrfTokenValid('suivi-'.$suivi->getId(), (string) $request->request->get('_token'))) {
            $suivi->setStatut($statut);
            $mission = $suivi->getMission();
            if ($mission) {
                $this->chronologie->log($mission, sprintf('%s « %s » : %s', $suivi->getType()->label(), $suivi->getLibelle(), $suivi->getStatutLibelle()));
                $mission->touch();
            }
            $this->em->flush();
        }

        return $this->retour($suivi);
    }

    #[Route('/suivis/{id}/supprimer', name: 'app_suivi_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Suivi $suivi): Response
    {
        if ($this->isCsrfTokenValid('suivi-'.$suivi->getId(), (string) $request->request->get('_token'))) {
            if ($suivi->getFichier()) {
                @unlink($this->projectDir.'/var/archives/'.basename($suivi->getFichier()));
            }
            $mission = $suivi->getMission();
            $reponse = $this->retour($suivi);
            if ($mission) {
                $this->chronologie->log($mission, sprintf('%s supprimé(e) : %s', $suivi->getType()->label(), $suivi->getLibelle()));
                $mission->getSuivis()->removeElement($suivi);
                $mission->touch();
            }
            $this->em->remove($suivi);
            $this->em->flush();

            return $reponse;
        }

        return $this->retour($suivi);
    }

    #[Route('/suivis/{id}/telecharger', name: 'app_suivi_download', requirements: ['id' => '\d+'])]
    public function download(Suivi $suivi): Response
    {
        $chemin = $suivi->getFichier() ? $this->projectDir.'/var/archives/'.basename($suivi->getFichier()) : null;
        if (!$chemin || !is_file($chemin)) {
            throw $this->createNotFoundException('Fichier introuvable.');
        }

        $reponse = new BinaryFileResponse($chemin);
        $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $suivi->getNomFichier() ?? 'fichier', 'fichier');

        return $reponse;
    }

    private function retour(Suivi $suivi): Response
    {
        return $this->redirectToRoute('app_mission_onglet', ['id' => $suivi->getMission()?->getId(), 'onglet' => $suivi->getType()->onglet()]);
    }
}
