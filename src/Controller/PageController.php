<?php

namespace App\Controller;

use App\Entity\EntreeCabinet;
use App\Entity\Document;
use App\Service\DocumentExporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\NotBlank;

class PageController extends AbstractController
{
    public const TITRES = ['support' => 'Demandes de support', 'fiches-juridiques' => 'Fiches du cabinet', 'manuel' => 'Manuel utilisateur', 'faq' => 'Questions fréquentes'];

    public function __construct(private readonly EntityManagerInterface $em) {}

    #[Route('/compte/{page}', name: 'app_page_compte', requirements: ['page' => 'gestion|commandes|factures|credits|connecteurs|preferences'], methods: ['GET', 'POST'])]
    public function compte(Request $request, string $page): Response
    {
        return $this->redirect($this->generateUrl('app_profil').($page === 'preferences' ? '#preferences' : '#coordonnees'), $request->isMethod('POST') ? 303 : 302);
    }

    #[Route('/aide/{page}', name: 'app_page_aide', requirements: ['page' => 'support|fiches-juridiques|manuel|faq'], methods: ['GET', 'POST'])]
    public function aide(Request $request, string $page): Response
    {
        if (in_array($page, ['support', 'fiches-juridiques'], true)) { $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE'); }
        return $this->registre($request, $page);
    }

    private function registre(Request $request, string $page, ?EntreeCabinet $modification = null): Response
    {
        $configuration = false;
        $lecture = in_array($page, ['manuel', 'faq'], true);
        $ecriture = !$lecture && ($page === 'support' || $this->isGranted('ADMIN_JURIDIQUE'));
        $entrees = $this->em->getRepository(EntreeCabinet::class)->findBy(['rubrique' => $page], ['id' => 'DESC']);
        $courante = $modification;
        $form = null;
        if ($ecriture) {
            $builder = $this->createFormBuilder($courante?->getDonnees());
            $builder->add('titre', TextType::class, ['label' => 'Libellé / référence', 'constraints' => [new NotBlank()]])
                ->add('statut', ChoiceType::class, ['label' => 'Statut', 'choices' => ['À traiter' => 'À traiter', 'En cours' => 'En cours', 'Terminé' => 'Terminé', 'Annulé' => 'Annulé']])
                ->add('notes', TextareaType::class, ['label' => 'Détail', 'required' => false]);
            $form = $builder->add('save', SubmitType::class, ['label' => $configuration ? 'Enregistrer' : 'Ajouter au registre'])->getForm();
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $data = $form->getData();
                $entree = $courante ?? (new EntreeCabinet())->setRubrique($page);
                $entree->setTitre((string) ($data['titre'] ?? $data['cabinet'] ?? self::TITRES[$page]))->setDonnees($data);
                $this->em->persist($entree);
                $this->em->flush();
                $this->addFlash('success', $page === 'support' ? 'Demande enregistrée dans le registre du cabinet.' : 'Informations enregistrées.');
                return $this->redirectToRoute(in_array($page, ['support', 'fiches-juridiques'], true) ? 'app_page_aide' : 'app_page_compte', ['page' => $page]);
            }
        }
        return $this->render('page/espace.html.twig', ['titre' => self::TITRES[$page], 'page' => $page, 'entrees' => $entrees, 'form' => $form, 'lecture' => $lecture, 'configuration' => $configuration]);
    }

    #[Route('/registre/{id}/modifier', name: 'app_registre_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function modifier(Request $request, EntreeCabinet $entree): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        if (!in_array($entree->getRubrique(), ['support', 'fiches-juridiques'], true)) {
            return $this->redirect($this->generateUrl('app_profil').($entree->getRubrique() === 'preferences' ? '#preferences' : '#coordonnees'));
        }
        return $this->registre($request, $entree->getRubrique(), $entree);
    }

    #[Route('/registre/{id}/statut', name: 'app_registre_statut', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function statut(Request $request, EntreeCabinet $entree): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        if (!in_array($entree->getRubrique(), ['support', 'fiches-juridiques'], true)) { return $this->redirectToRoute('app_profil'); }
        $statut = (string) $request->request->get('statut');
        if ($this->isCsrfTokenValid('registre-'.$entree->getId(), (string) $request->request->get('_token')) && in_array($statut, ['À traiter', 'En cours', 'Terminé', 'Annulé'], true)) {
            $entree->setDonnees(array_replace($entree->getDonnees(), ['statut' => $statut]));
            $this->em->flush();
        }
        return $this->redirectToRoute(in_array($entree->getRubrique(), ['support', 'fiches-juridiques'], true) ? 'app_page_aide' : 'app_page_compte', ['page' => $entree->getRubrique()]);
    }

    #[Route('/registre/{id}/pdf', name: 'app_registre_pdf', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function pdf(EntreeCabinet $entree, DocumentExporter $exporter): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        $document = (new Document())->setTitre($entree->getTitre());
        $document->setContenu($this->renderView('pdf/registre.html.twig', ['entree' => $entree]));
        return new Response($exporter->pdf($document), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }
}
