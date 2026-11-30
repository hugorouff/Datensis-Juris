<?php

namespace App\Controller;

use App\Entity\Fiche;
use App\Entity\Dossier;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints as Assert;
use App\Enum\FicheType;
use App\Form\ChampsFormulaire;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormError;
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
        $dossier = $this->dossier($request);
        $q = trim((string) $request->query->get('q', ''));

        $qb = $this->em->getRepository(Fiche::class)->createQueryBuilder('f')
            ->andWhere('f.type = :t')->setParameter('t', $type)
            ->orderBy('f.libelle', 'ASC');
        if ($dossier) { $qb->andWhere('f.dossier = :dossier')->setParameter('dossier', $dossier); }
        else { $qb->andWhere('f.dossier IS NULL'); }
        if ($q !== '') {
            $qb->andWhere('LOWER(f.libelle) LIKE :q')->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        $etiquettes = array_column($type->schema(), 'label', 'name');
        $colonnes = [];
        foreach ($type->colonnes() as $c) {
            $colonnes[$c] = $etiquettes[$c] ?? $c;
        }

        return $this->render('fiche/index.html.twig', [
            'dossier' => $dossier,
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
        $dossier = $this->dossier($request);
        if (!$dossier) { return $this->redirectToRoute('app_dossier_index'); }
        return $this->formulaire($request, $this->type($slug), $slug, null, $dossier);
    }

    #[Route('/{id}', name: 'app_fiche_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, string $slug, Fiche $fiche): Response
    {
        $type = $this->type($slug);
        if ($fiche->getType() !== $type) {
            throw $this->createNotFoundException();
        }

        return $this->formulaire($request, $type, $slug, $fiche, $fiche->getDossier());
    }

    #[Route('/{id}/supprimer', name: 'app_fiche_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, string $slug, Fiche $fiche): Response
    {
        if ($fiche->getType() === $this->type($slug) && $this->isCsrfTokenValid('delete-fiche-'.$fiche->getId(), (string) $request->request->get('_token'))) {
            $missions = $this->em->getRepository(\App\Entity\Mission::class)->findBy($fiche->getDossier() ? ['dossier'=>$fiche->getDossier()] : []);
            foreach ($missions as $mission) {
                foreach (\App\Service\QuestionnaireCatalogue::champs($mission->getModele()) as $champ) {
                    if (in_array($champ['type'] ?? '', ['personne','personnes'], true) && in_array((string) $fiche->getId(), array_map('strval', (array) ($mission->getReponses()[$champ['name']] ?? [])), true)) {
                        $this->addFlash('danger', 'Cette fiche est utilisée par une mission et ne peut pas être supprimée.');
                        return $this->redirectToRoute('app_fiche_edit', ['slug'=>$slug, 'id'=>$fiche->getId()]);
                    }
                }
            }
            $this->em->remove($fiche);
            $this->em->flush();
            $this->addFlash('success', 'Fiche supprimée.');
        }

        return $this->redirectToRoute('app_fiche_index', ['slug' => $slug, 'dossier' => $fiche->getDossier()?->getId()]);
    }

    private function formulaire(Request $request, FicheType $type, string $slug, ?Fiche $fiche, ?Dossier $dossier): Response
    {
        $builder = $this->createFormBuilder($fiche?->getDonnees() ?? []);
        foreach ($type->schema() as $champ) {
            ChampsFormulaire::ajouter($builder, $champ, false, $dossier);
        }
        if (!$dossier && $fiche) {
            $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
            $builder->add('rattachement', EntityType::class, ['class' => Dossier::class, 'choice_label' => 'raisonSociale', 'label' => 'Rattacher à une société', 'mapped' => false, 'required' => false, 'placeholder' => '— Fiche historique non rattachée —']);
        }
        if (in_array($type, [FicheType::PERSONNE_PHYSIQUE, FicheType::PERSONNE_MORALE], true)) {
            $builder->add('qualite_juridique', ChoiceType::class, ['label'=>'Qualité dans cette société', 'required'=>false, 'choices'=>['Associé / actionnaire'=>'associe', 'Dirigeant / mandataire'=>'dirigeant', 'Associé et dirigeant'=>'associe_dirigeant', 'Bénéficiaire effectif'=>'beneficiaire_effectif', 'Autre contact'=>'autre']]);
            $builder->add('titres_sociaux', TextType::class, ['label'=>'Nombre de titres (si applicable)', 'required'=>false, 'constraints'=>[new Assert\Regex(pattern:'/^\d+$/', message:'Saisissez un entier positif ou nul.'), new Assert\Length(max:18)]]);
            $builder->add('fonction_juridique', TextType::class, ['label'=>'Fonction ou mandat', 'required'=>false, 'constraints'=>[new Assert\Length(max:150)]]);
        }
        $builder->add('save', SubmitType::class, ['label' => 'Enregistrer']);
        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $form->has('rattachement') && ($cible = $form->get('rattachement')->getData())) {
            foreach ($this->em->getRepository(\App\Entity\Mission::class)->findAll() as $mission) {
                if ($mission->getDossier()?->getId() === $cible->getId()) { continue; }
                foreach (\App\Service\QuestionnaireCatalogue::champs($mission->getModele()) as $champ) {
                    if (in_array($champ['type'] ?? '', ['personne','personnes'], true) && in_array((string) $fiche->getId(), array_map('strval', (array) ($mission->getReponses()[$champ['name']] ?? [])), true)) {
                        $form->get('rattachement')->addError(new FormError('Cette fiche est utilisée par une autre société. Vérifiez les missions avant de la rattacher.'));
                        break 2;
                    }
                }
            }
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $donnees = array_filter(
                array_diff_key((array) $form->getData(), ['save' => true]),
                static fn ($v) => $v !== null && $v !== '',
            );
            $fiche ??= (new Fiche($type))->setDossier($dossier);
            if (!$dossier && $form->has('rattachement')) {
                $fiche->setDossier($form->get('rattachement')->getData());
            }
            $fiche->setDonnees(array_diff_key($fiche->getDonnees(), (array) $form->getData()) + $donnees);
            $this->em->persist($fiche);
            $this->em->flush();
            $this->addFlash('success', 'Fiche enregistrée.');

            return $this->redirectToRoute('app_fiche_index', ['slug' => $slug, 'dossier' => $fiche->getDossier()?->getId()]);
        }

        return $this->render('fiche/form.html.twig', ['form' => $form, 'type' => $type, 'slug' => $slug, 'fiche' => $fiche, 'dossier' => $dossier]);
    }

    private function dossier(Request $request): ?Dossier
    {
        $id = $request->query->getInt('dossier');
        if (!$id) {
            $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
            return null;
        }
        $dossier = $this->em->find(Dossier::class, $id) ?? throw $this->createNotFoundException();
        if (!$this->isGranted('ADMIN_JURIDIQUE')) {
            $idUtilisateur = $this->getUser()?->getId();
            if (!$dossier->getCollaborateurs()->exists(static fn ($key, $u) => $u->getId() === $idUtilisateur)) {
                throw $this->createNotFoundException();
            }
        }
        return $dossier;
    }

    private function type(string $slug): FicheType
    {
        return FicheType::fromSlug($slug) ?? throw $this->createNotFoundException();
    }
}
