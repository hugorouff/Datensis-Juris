<?php

namespace App\Controller;

use App\Entity\Clause;
use App\Form\ClauseType;
use App\Service\DocumentGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/base-de-donnees/clausier')]
class ClauseController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentGenerator $generator,
    ) {
    }

    #[Route('', name: 'app_clause_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        $q = trim((string) $request->query->get('q', ''));
        $qb = $this->em->getRepository(Clause::class)->createQueryBuilder('c')->orderBy('c.categorie', 'ASC')->addOrderBy('c.titre', 'ASC');
        if ($q !== '') {
            $qb->andWhere('LOWER(c.titre) LIKE :q OR LOWER(c.code) LIKE :q')->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        return $this->render('clause/index.html.twig', ['clauses' => $qb->getQuery()->getResult(), 'q' => $q]);
    }

    #[Route('/nouvelle', name: 'app_clause_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        return $this->formulaire($request, new Clause(), 'Nouvelle clause');
    }

    #[Route('/{id}', name: 'app_clause_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Clause $clause): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        return $this->formulaire($request, $clause, 'Modifier la clause');
    }

    #[Route('/{id}/supprimer', name: 'app_clause_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Clause $clause): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        if ($this->isCsrfTokenValid('delete-clause-'.$clause->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($clause);
            $this->em->flush();
            $this->addFlash('success', 'Clause supprimée.');
        }

        return $this->redirectToRoute('app_clause_index');
    }

    private function formulaire(Request $request, Clause $clause, string $titre): Response
    {
        $form = $this->createForm(ClauseType::class, $clause);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($erreur = $this->generator->valider($clause->getContenu())) {
                $form->get('contenu')->addError(new FormError('Erreur dans le texte : '.$erreur));
            } else {
                $this->em->persist($clause);
                $this->em->flush();
                $this->addFlash('success', 'Clause enregistrée.');

                return $this->redirectToRoute('app_clause_index');
            }
        }

        return $this->render('clause/form.html.twig', ['form' => $form, 'titre' => $titre, 'clause' => $clause]);
    }
}
