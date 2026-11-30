<?php

namespace App\Controller;

use App\Entity\EntreeCabinet;
use App\Entity\User;
use App\Form\UtilisateurType;
use App\Form\PreferencesType;
use App\Service\PreferencesCabinet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\NotBlank;

final class ProfilCabinetController extends AbstractController
{
    #[Route('/profil', name: 'app_profil', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em, FormFactoryInterface $forms, PreferencesCabinet $reglages, Security $security): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $gestionJuridique = $this->isGranted('ADMIN_JURIDIQUE');
        if (!$gestionJuridique && ($request->request->has('profil_client') || $request->request->has('preferences'))) { throw $this->createAccessDeniedException(); }
        $repo = $em->getRepository(EntreeCabinet::class);
        $profil = !$gestionJuridique ? null : $repo->findOneBy(['rubrique' => 'gestion'], ['id' => 'DESC']);
        $preferences = !$gestionJuridique ? null : $repo->findOneBy(['rubrique' => 'preferences'], ['id' => 'DESC']);
        $profilForm = $preferencesForm = $utilisateurForm = null;
        $edition = null;
        $utilisateurs = [];
        $portefeuilles = [];
        if ($request->isMethod('POST')) { $this->denyAccessUnlessGranted('ROLE_ADMIN'); }
        if ($this->isGranted('ROLE_ADMIN')) {
            if ($gestionJuridique) {
            $profilForm = $forms->createNamedBuilder('profil_client', FormType::class, $profil?->getDonnees(), ['action' => $this->generateUrl('app_profil').'#coordonnees'])
                ->add('cabinet', TextType::class, ['label' => 'Nom du cabinet', 'constraints' => [new NotBlank()]])
                ->add('adresse', TextareaType::class, ['label' => 'Adresse', 'required' => false])
                ->add('email', EmailType::class, ['label' => 'Adresse mail', 'required' => false])
                ->add('telephone', TextType::class, ['label' => 'Téléphone', 'required' => false])
                ->add('logo_fichier', FileType::class, ['label'=>'Logo des PDF (PNG ou JPEG)', 'mapped'=>false, 'required'=>false, 'constraints'=>[new Image(maxSize:'2M', mimeTypes:['image/png','image/jpeg'], maxWidth:800, maxHeight:800)]])
                ->add('supprimer_logo', CheckboxType::class, ['label'=>'Retirer le logo des PDF', 'mapped'=>false, 'required'=>false])
                ->add('save', SubmitType::class, ['label' => 'Enregistrer le profil'])->getForm();
            $optionsPreferences = $reglages->lire();
            if ($optionsPreferences['numerotation'] === null) { $optionsPreferences['numerotation'] = array_values($reglages->modelesNumerotes()); }
            else { $optionsPreferences['numerotation'] = array_values(array_intersect((array) $optionsPreferences['numerotation'], array_values($reglages->modelesNumerotes()))); }
            $preferencesForm = $forms->createNamed('preferences', PreferencesType::class, $optionsPreferences, ['action'=>$this->generateUrl('app_profil').'#preferences']);
            }
            if ($request->query->getInt('utilisateur') > 0) {
                $edition = $em->find(User::class, $request->query->getInt('utilisateur')) ?? throw $this->createNotFoundException('Utilisateur introuvable.');
            }
            $soiMeme = $edition && $edition->getId() === $this->getUser()?->getId();
            if ($edition) {
                $roles = $edition->getAssignedRoles();
                $utilisateurForm = $forms->createNamed('utilisateur', UtilisateurType::class, null, [
                    'soi_meme' => $soiMeme,
                    'roles_initiaux' => $soiMeme ? array_values(array_diff($roles, ['ROLE_ADMIN'])) : (in_array('ROLE_ADMIN', $roles, true) ? 'ROLE_ADMIN' : (in_array('ROLE_CHEF_CABINET', $roles, true) ? 'ROLE_CHEF_CABINET' : 'ROLE_USER')),
                    'action' => $this->generateUrl('app_profil', ['utilisateur' => $edition->getId()]).'#equipe',
                ]);
            }
            foreach ([['gestion', $profil, $profilForm, 'coordonnees'], ['preferences', $preferences, $preferencesForm, 'preferences']] as [$rubrique, $entree, $form, $ancre]) {
                if (!$form) { continue; }
                $form->handleRequest($request);
                if ($form->isSubmitted() && $form->isValid()) {
                    $data = $form->getData();
                    if ($rubrique === 'gestion' && ($form->get('supprimer_logo')->getData() || $form->get('logo_fichier')->getData())) {
                        $logoPrefs = $reglages->lire();
                        if ($form->get('supprimer_logo')->getData()) { $logoPrefs['logo'] = null; }
                        if ($fichier = $form->get('logo_fichier')->getData()) { $logoPrefs['logo'] = 'data:'.$fichier->getMimeType().';base64,'.base64_encode($fichier->getContent()); }
                        $preferences ??= (new EntreeCabinet())->setRubrique('preferences');
                        $preferences->setTitre('Préférences générales')->setDonnees($logoPrefs);
                        $em->persist($preferences);
                    }
                    if ($rubrique === 'preferences') {
                        $data = array_replace($reglages->lire(), $data);
                        if ($form->get('supprimer_logo')->getData()) { $data['logo'] = null; }
                        if ($fichier = $form->get('logo_fichier')->getData()) { $data['logo'] = 'data:'.$fichier->getMimeType().';base64,'.base64_encode($fichier->getContent()); }
                    }
                    $entree ??= (new EntreeCabinet())->setRubrique($rubrique);
                    $entree->setTitre($data['cabinet'] ?? 'Préférences générales')->setDonnees($data);
                    $em->persist($entree);
                    $em->flush();
                    $this->addFlash('success', $rubrique === 'gestion' ? 'Profil enregistré.' : 'Préférences enregistrées.');
                    return $this->redirect($this->generateUrl('app_profil').'#'.$ancre, Response::HTTP_SEE_OTHER);
                }
            }
            $utilisateurForm?->handleRequest($request);
            if ($utilisateurForm?->isSubmitted() && $utilisateurForm->isValid()) {
                $choix = $utilisateurForm->get('roles')->getData();
                $edition->setRoles($soiMeme ? array_merge(['ROLE_ADMIN'], $choix ?? []) : [$choix]);
                $em->flush();
                if ($soiMeme) { $security->login($edition, 'form_login', 'main'); }
                $this->addFlash('success', 'Rôles enregistrés. Aucun mot de passe modifié.');
                return $this->redirect($this->generateUrl('app_profil').'#equipe', Response::HTTP_SEE_OTHER);
            }
            $utilisateurs = $em->getRepository(User::class)->findBy([], ['nom' => 'ASC']);
            if ($gestionJuridique) {
            $affectations = $em->getRepository(\App\Entity\Dossier::class)->createQueryBuilder('d')
                ->select('d.id AS dossierId, d.raisonSociale AS societe, c.id AS utilisateurId')
                ->innerJoin('d.collaborateurs', 'c')->orderBy('d.raisonSociale', 'ASC')->getQuery()->getArrayResult();
            foreach ($affectations as $affectation) {
                $portefeuilles[$affectation['utilisateurId']][] = $affectation;
            }
            }
        }
        $invalide = false;
        foreach ([$profilForm, $preferencesForm, $utilisateurForm] as $form) {
            if ($form?->isSubmitted() && !$form->isValid()) { $invalide = true; }
        }
        return $this->render('page/profil.html.twig', [
            'profil' => $profil?->getDonnees() ?? [], 'preferences' => $gestionJuridique ? $reglages->lire() : [], 'gestionJuridique' => $gestionJuridique,
            'profilForm' => $profilForm, 'preferencesForm' => $preferencesForm, 'utilisateurForm' => $utilisateurForm,
            'utilisateurs' => $utilisateurs, 'edition' => $edition, 'portefeuilles' => $portefeuilles,
        ], new Response(status: $invalide ? 422 : 200));
    }
}
