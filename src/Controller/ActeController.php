<?php

namespace App\Controller;

use App\Entity\Acte;
use App\Entity\ActeModele;
use App\Entity\Dossier;
use App\Entity\User;
use App\Service\ActeGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

class ActeController extends AbstractController
{
    /** Étape 1 : choisir un modèle. */
    #[Route('/dossiers/{id}/actes/nouveau', name: 'app_acte_choisir', requirements: ['id' => '\d+'])]
    public function choisir(Dossier $dossier, EntityManagerInterface $em): Response
    {
        return $this->render('acte/choisir.html.twig', [
            'dossier' => $dossier,
            'modeles' => $em->getRepository(ActeModele::class)->findBy(['actif' => true], ['titre' => 'ASC']),
        ]);
    }

    /** Étape 2 : remplir le formulaire (généré à partir des champs du modèle) puis produire le PDF. */
    #[Route('/dossiers/{id}/actes/nouveau/{code}', name: 'app_acte_new', requirements: ['id' => '\d+', 'code' => '[a-z0-9-]+'], methods: ['GET', 'POST'])]
    public function new(Request $request, Dossier $dossier, string $code, EntityManagerInterface $em, ActeGenerator $generator): Response
    {
        $modele = $em->getRepository(ActeModele::class)->findOneBy(['code' => $code, 'actif' => true])
            ?? throw $this->createNotFoundException('Modèle introuvable.');

        $builder = $this->createFormBuilder(\App\Service\DossierQuestionnaire::proposer($dossier, $modele->getChamps()));
        foreach ($modele->getChamps() as $champ) {
            $this->ajouterChamp($builder, $champ);
        }
        $builder->add('generer', SubmitType::class, ['label' => 'Générer le PDF']);
        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $acte = (new Acte())
                ->setDossier($dossier)
                ->setModele($modele)
                ->setTitre($modele->getTitre())
                ->setDonnees(array_diff_key($form->getData() ?? [], ['generer' => true]));

            if ($this->getUser() instanceof User) {
                $acte->setCreatedBy($this->getUser());
            }

            $acte->setFichier($generator->generer($acte));
            $dossier->touch();
            $em->persist($acte);
            $em->flush();

            $this->addFlash('success', 'Acte généré. Vous pouvez le télécharger ci-dessous.');

            return $this->redirectToRoute('app_dossier_show', ['id' => $dossier->getId()]);
        }

        return $this->render('acte/new.html.twig', ['form' => $form, 'dossier' => $dossier, 'modele' => $modele]);
    }

    #[Route('/actes/{id}/pdf', name: 'app_acte_pdf', requirements: ['id' => '\d+'])]
    public function pdf(Acte $acte, ActeGenerator $generator): Response
    {
        $chemin = $generator->cheminPdf($acte) ?? throw $this->createNotFoundException('Fichier PDF introuvable.');

        $reponse = new BinaryFileResponse($chemin);
        $reponse->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            sprintf('%s - %s.pdf', $acte->getDossier()?->getRaisonSociale(), $acte->getTitre()),
            'acte.pdf',
        );

        return $reponse;
    }

    #[Route('/actes/{id}/supprimer', name: 'app_acte_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Acte $acte, EntityManagerInterface $em, ActeGenerator $generator): Response
    {
        $dossierId = $acte->getDossier()?->getId();

        if ($this->isCsrfTokenValid('delete-acte-'.$acte->getId(), (string) $request->request->get('_token'))) {
            if ($chemin = $generator->cheminPdf($acte)) {
                @unlink($chemin);
            }
            $em->remove($acte);
            $em->flush();
            $this->addFlash('success', 'Acte supprimé.');
        }

        return $this->redirectToRoute('app_dossier_show', ['id' => $dossierId]);
    }

    /** @param array<string, mixed> $champ */
    private function ajouterChamp(FormBuilderInterface $builder, array $champ): void
    {
        $nom = (string) ($champ['name'] ?? throw new \InvalidArgumentException('Champ sans "name" dans le modèle.'));
        $options = ['label' => $champ['label'] ?? $nom, 'required' => $champ['required'] ?? true];

        match ($champ['type'] ?? 'text') {
            'textarea' => $builder->add($nom, TextareaType::class, $options + ['attr' => ['rows' => 4]]),
            'date' => $builder->add($nom, DateType::class, $options + ['widget' => 'single_text', 'input' => 'string']),
            'number' => $builder->add($nom, NumberType::class, $options + ['scale' => 2, 'html5' => true]),
            'choice' => $builder->add($nom, ChoiceType::class, $options + [
                'choices' => array_combine($champ['choices'] ?? [], $champ['choices'] ?? []),
                'placeholder' => '— Choisir —',
            ]),
            default => $builder->add($nom, TextType::class, $options),
        };
    }
}
