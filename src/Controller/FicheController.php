<?php

namespace App\Controller;

use App\Entity\Fiche;
use App\Enum\FicheType;
use App\Form\ChampsFormulaire;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Base de données : personnes physiques, personnes morales, organismes, banques. */
#[Route('/base-de-donnees/{slug}', requirements: ['slug' => 'personnes-physiques|personnes-morales|organismes|banques'])]
class FicheController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'app_fiche_index', methods: ['GET'])]
    public function index(Request $request, string $slug): Response
    {
        $type = $this->type($slug);
        $q = trim((string) $request->query->get('q', ''));

        $qb = $this->em->getRepository(Fiche::class)->createQueryBuilder('f')
            ->andWhere('f.type = :t')->setParameter('t', $type)
            ->orderBy('f.libelle', 'ASC');
        if ($q !== '') {
            $qb->andWhere('LOWER(f.libelle) LIKE :q')->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        $etiquettes = array_column($type->schema(), 'label', 'name');
        $colonnes = [];
        foreach ($type->colonnes() as $c) {
            $colonnes[$c] = $etiquettes[$c] ?? $c;
        }

        return $this->render('fiche/index.html.twig', [
            'type' => $type,
            'slug' => $slug,
            'fiches' => $qb->getQuery()->getResult(),
            'colonnes' => $colonnes,
            'q' => $q,
        ]);
    }

    #[Route('/nouveau', name: 'app_fiche_new', methods: ['GET', 'POST'])]
    public function new(Request $request, string $slug): Response
    {
        return $this->formulaire($request, $this->type($slug), $slug, null);
    }

    #[Route('/{id}', name: 'app_fiche_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, string $slug, Fiche $fiche): Response
    {
        $type = $this->type($slug);
        if ($fiche->getType() !== $type) {
            throw $this->createNotFoundException();
        }

        return $this->formulaire($request, $type, $slug, $fiche);
    }

    #[Route('/{id}/supprimer', name: 'app_fiche_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, string $slug, Fiche $fiche): Response
    {
        if ($fiche->getType() === $this->type($slug) && $this->isCsrfTokenValid('delete-fiche-'.$fiche->getId(), (string) $request->request->get('_token'))) {
            $this->em->remove($fiche);
            $this->em->flush();
            $this->addFlash('success', 'Fiche supprimée.');
        }

        return $this->redirectToRoute('app_fiche_index', ['slug' => $slug]);
    }

    private function formulaire(Request $request, FicheType $type, string $slug, ?Fiche $fiche): Response
    {
        $builder = $this->createFormBuilder($fiche?->getDonnees() ?? []);
        foreach ($type->schema() as $champ) {
            ChampsFormulaire::ajouter($builder, $champ, false);
        }
        $builder->add('save', SubmitType::class, ['label' => 'Enregistrer']);
        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = array_filter(
                array_diff_key((array) $form->getData(), ['save' => true]),
                static fn ($v) => $v !== null && $v !== '',
            );
            $fiche ??= new Fiche($type);
            $fiche->setDonnees($donnees);
            $this->em->persist($fiche);
            $this->em->flush();
            $this->addFlash('success', 'Fiche enregistrée.');

            return $this->redirectToRoute('app_fiche_index', ['slug' => $slug]);
        }

        return $this->render('fiche/form.html.twig', ['form' => $form, 'type' => $type, 'slug' => $slug, 'fiche' => $fiche]);
    }

    private function type(string $slug): FicheType
    {
        return FicheType::fromSlug($slug) ?? throw $this->createNotFoundException();
    }
}
