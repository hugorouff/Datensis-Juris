<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Les anciennes adresses renvoient vers le profil unifié. */
#[Route('/compte/utilisateurs')]
#[IsGranted('ROLE_ADMIN')]
class UtilisateurController extends AbstractController
{
    #[Route('', name: 'app_utilisateur_index', methods: ['GET'])]
    #[Route('/nouveau', name: 'app_utilisateur_new', methods: ['GET', 'POST'])]
    public function index(): Response
    {
        return $this->redirect($this->generateUrl('app_profil').'#equipe', 303);
    }

    #[Route('/{id}', name: 'app_utilisateur_edit', requirements: ['id' => '\\d+'], methods: ['GET', 'POST'])]
    public function edit(User $user): Response
    {
        return $this->redirect($this->generateUrl('app_profil', ['utilisateur' => $user->getId()]).'#equipe', 303);
    }
}
