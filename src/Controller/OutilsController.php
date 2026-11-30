<?php

namespace App\Controller;

use App\Entity\Dossier;
use App\Entity\User;
use App\Service\FecAuditor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotEqualTo;

#[Route('/outils')]
class OutilsController extends AbstractController
{
    /** Audit FEC : contrôles de structure et d'équilibre d'un Fichier des Écritures Comptables. */
    #[Route('/audit-fec', name: 'app_outils_fec', methods: ['GET', 'POST'])]
    public function fec(Request $request, FecAuditor $auditor, \App\Service\FecImport $import, \App\Service\EntrepriseFec $entreprise): Response
    {
        $form = $this->createFormBuilder()
            ->add('fichier', FileType::class, [
                'label' => 'Fichier FEC (.txt ou .csv)',
                'constraints' => [new NotBlank(message: 'Choisissez un fichier.'), new File(maxSize: '50M')],
                'attr' => ['accept' => '.txt,.csv'],
                'help' => 'Si le fichier est volumineux, augmentez upload_max_filesize et post_max_size dans php.ini.',
            ])
            ->add('save', SubmitType::class, ['label' => 'Lancer l’audit'])
            ->getForm();
        $form->handleRequest($request);

        $rapport = null;
        $nom = null;
        $brouillon = null;
        $erreurImport = null;
        $session = $request->getSession();
        if ($form->isSubmitted()) { $session->remove("fec_creation"); }
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $fichier */
            $fichier = $form->get('fichier')->getData();
            if (!$fichier instanceof UploadedFile || !$fichier->isValid()) {
                $form->addError(new FormError('Le fichier n’a pas été reçu correctement. Sélectionnez-le à nouveau.'));
            } else {
                $nom = $fichier->getClientOriginalName();
                $rapport = $auditor->auditer($fichier->getPathname());
                if (!$rapport['anomalies'] && ($this->isGranted('ADMIN_JURIDIQUE') || $this->isGranted('ROLE_CHEF_CABINET'))) {
                    try {
                        $synthese = $import->analyser($fichier->getPathname(), $nom, null);
                        $synthese['identite_publique'] = $entreprise->rechercher($synthese['siren']);
                        $brouillon = bin2hex(random_bytes(16));
                        $session->set('fec_creation', ['token'=>$brouillon, 'user'=>$this->getUser()->getUserIdentifier(), 'expires'=>time()+1800, 'data'=>$synthese]);
                    } catch (\InvalidArgumentException $e) { $erreurImport = $e->getMessage(); }
                }
            }
        }

        return $this->render('outils/fec.html.twig', ['form' => $form, 'rapport' => $rapport, 'nom' => $nom, 'brouillon'=>$brouillon, 'erreurImport'=>$erreurImport],
            new Response(status: $request->isMethod('POST') && $rapport === null ? 422 : 200));
    }

    /** Transfert de portefeuille : reprend les dossiers d'un collaborateur pour un autre. */
    #[Route('/transfert-de-portefeuille', name: 'app_outils_transfert', methods: ['GET', 'POST'])]
    #[IsGranted('ADMIN_JURIDIQUE')]
    public function transfert(Request $request, EntityManagerInterface $em): Response
    {
        $options = ['class' => User::class, 'choice_label' => 'nom', 'placeholder' => '— Choisir —', 'constraints' => [new NotBlank()]];
        $form = $this->createFormBuilder()
            ->add('source', EntityType::class, ['label' => 'Transférer les dossiers de'] + $options)
            ->add('cible', EntityType::class, ['label' => 'Vers'] + $options)
            ->add('save', SubmitType::class, ['label' => 'Transférer'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var User $source */
            $source = $form->get('source')->getData();
            /** @var User $cible */
            $cible = $form->get('cible')->getData();

            if ($source === $cible) {
                $this->addFlash('danger', 'Choisissez deux collaborateurs différents.');
            } else {
                $n = 0;
                foreach ($em->getRepository(Dossier::class)->findAll() as $dossier) {
                    if ($dossier->getCollaborateurs()->contains($source)) {
                        $dossier->removeCollaborateur($source)->addCollaborateur($cible);
                        ++$n;
                    }
                }
                $em->flush();
                $this->addFlash('success', sprintf('%d dossier(s) transféré(s) de %s vers %s.', $n, $source->getNom(), $cible->getNom()));

                return $this->redirectToRoute('app_outils_transfert');
            }
        }

        return $this->render('outils/transfert.html.twig', ['form' => $form]);
    }

    #[Route('/roles-et-permissions', name: 'app_outils_roles', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function roles(EntityManagerInterface $em): Response
    {
        return $this->render('outils/roles.html.twig', [
            'utilisateurs' => $em->getRepository(User::class)->findBy([], ['nom' => 'ASC']),
        ]);
    }
}
