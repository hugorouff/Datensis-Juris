<?php
namespace App\Controller;
use App\Entity\Dossier;
use App\Entity\FecSynthese;
use App\Service\FecImport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{FileType, CheckboxType, SubmitType};
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
final class FecDossierController extends AbstractController
{
    #[Route('/dossiers/{id}/fec', name:'app_dossier_fec', requirements:['id'=>'\d+'], methods:['GET','POST'])]
    public function index(Dossier $dossier, Request $request, FecImport $import, EntityManagerInterface $em, \App\Service\FecAuditor $auditor): Response
    {
        // Le subscriber de confidentialité contrôle aussi les arguments Dossier.
        $this->denyAccessUnlessGranted('ROLE_USER');
        $form = $this->createFormBuilder()->add('fichier', FileType::class, ['label'=>'FEC de la société','constraints'=>[new Assert\NotBlank(),new Assert\File(maxSize:'50M')]])
            ->add('confirmer', CheckboxType::class, ['label'=>'Enregistrer cette synthèse pour cet exercice (remplace uniquement le FEC de même clôture). Je confirme la société et l’exercice.', 'required'=>false])
            ->add('save', SubmitType::class, ['label'=>'Analyser / importer'])->getForm();
        $form->handleRequest($request); $apercu = null;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $file = $form->get('fichier')->getData();
                if ($auditor->auditer($file->getPathname())['anomalies']) { throw new \InvalidArgumentException('Le FEC contient des anomalies. Corrigez-le avant import.'); }
                $apercu = $import->analyser($file->getPathname(), $file->getClientOriginalName(), $dossier->getSiren());
                if ($form->get('confirmer')->getData()) {
                    if (!$dossier->getSiren()) { $dossier->setSiren($apercu['siren']); }
                    $date = new \DateTimeImmutable($apercu['cloture']);
                    $fiche = $em->getRepository(FecSynthese::class)->findOneBy(['dossier'=>$dossier,'cloture'=>$date]) ?? new FecSynthese($dossier,$date);
                    $fiche->setDonnees($apercu); $em->persist($fiche);
                    if (!$dossier->getDateCloture()) { $dossier->setDateCloture($date); }
                    $em->flush();
                    $this->addFlash('success','Synthèse FEC enregistrée. Vérifiez les données juridiques avant toute génération d’acte.');
                    return $this->redirectToRoute('app_dossier_fec',['id'=>$dossier->getId(),'exercice'=>$apercu['cloture']],303);
                }
            } catch (\InvalidArgumentException $e) { $form->addError(new FormError($e->getMessage())); }
        }
        $exercices = $em->getRepository(FecSynthese::class)->createQueryBuilder('f')->select('f.cloture')->andWhere('f.dossier = :d')->setParameter('d',$dossier)->orderBy('f.cloture','DESC')->getQuery()->getArrayResult();
        $choisi = $request->query->get('exercice');
        $dates = array_map(static fn(array $e): string => $e['cloture']->format('Y-m-d'), $exercices);
        if (!$choisi || !in_array($choisi,$dates,true)) { $choisi=$dates[0] ?? null; }
        $enregistre = $choisi ? $em->getRepository(FecSynthese::class)->findOneBy(['dossier'=>$dossier,'cloture'=>new \DateTimeImmutable($choisi)]) : null;
        return $this->render('dossier/fec.html.twig',['dossier'=>$dossier,'form'=>$form,'apercu'=>$apercu,'synthese'=>$apercu ?? $enregistre?->getDonnees(),'exercices'=>$dates,'exercice'=>$choisi], new Response(status: $request->isMethod('POST') && !$form->isValid() ? 422 : 200));
    }
}
