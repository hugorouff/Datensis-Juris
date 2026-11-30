<?php
namespace App\Controller;
use App\Entity\Dossier;
use App\Entity\FecSynthese;
use App\Entity\Mission;
use App\Service\EntrepriseFec;
use App\Service\Chronologie;
use App\Service\FecImport;
use App\Service\FecMissions;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{FileType, CheckboxType, ChoiceType, SubmitType};
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
final class FecDossierController extends AbstractController
{
    #[Route('/dossiers/{id}/fec', name:'app_dossier_fec', requirements:['id'=>'\d+'], methods:['GET','POST'])]
    public function index(Dossier $dossier, Request $request, FecImport $import, EntityManagerInterface $em, \App\Service\FecAuditor $auditor, FecMissions $missionsFec, EntrepriseFec $entreprise): Response
    {
        // Le subscriber de confidentialité contrôle aussi les arguments Dossier.
        $this->denyAccessUnlessGranted('ROLE_USER');
        $form = $this->createFormBuilder()->add('fichier', FileType::class, ['label'=>'FEC de la société','constraints'=>[new Assert\NotBlank(),new Assert\File(maxSize:'50M')]])
            ->add('confirmer', CheckboxType::class, ['label'=>'Enregistrer cette synthèse pour cet exercice (remplace uniquement le FEC de même clôture). Je confirme la société et l’exercice.', 'required'=>false])
            ->add('creer_missions', CheckboxType::class, ['label'=>'Créer / compléter la mission annuelle adaptée après confirmation de l’import','required'=>false,'data'=>true])
            ->add('save', SubmitType::class, ['label'=>'Analyser / importer'])->getForm();
        $form->handleRequest($request); $apercu = null;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $file = $form->get('fichier')->getData();
                if ($auditor->auditer($file->getPathname())['anomalies']) { throw new \InvalidArgumentException('Le FEC contient des anomalies. Corrigez-le avant import.'); }
                $apercu = $import->analyser($file->getPathname(), $file->getClientOriginalName(), $dossier->getSiren());
                if ($form->get('confirmer')->getData()) {
                    $apercu['identite_publique'] = $entreprise->rechercher($apercu['siren']);
                    $bilan = $em->wrapInTransaction(function () use ($em,$dossier,$apercu,$form,$missionsFec): ?array {
                        $em->refresh($dossier,LockMode::PESSIMISTIC_WRITE);
                        if ($dossier->getSiren() && $dossier->getSiren() !== $apercu['siren']) { throw $this->createNotFoundException('Le SIREN a changé depuis le chargement du formulaire.'); }
                        if (!$dossier->getSiren()) { $dossier->setSiren($apercu['siren']); }
                        $date = new \DateTimeImmutable($apercu['cloture']);
                        $fiche = $em->getRepository(FecSynthese::class)->findOneBy(['dossier'=>$dossier,'cloture'=>$date]) ?? new FecSynthese($dossier,$date);
                        // Conserve l'identité publique déjà récupérée pour le même SIREN.
                        if (empty($apercu['identite_publique']) && ($fiche->getDonnees()['siren'] ?? null) === $apercu['siren'] && isset($fiche->getDonnees()['identite_publique'])) {
                            $apercu['identite_publique'] = $fiche->getDonnees()['identite_publique'];
                        }
                        $fiche->setDonnees($apercu); $em->persist($fiche);
                        if (!$dossier->getDateCloture()) { $dossier->setDateCloture($date); }
                        if (!$form->get('creer_missions')->getData()) { return null; }
                        return $missionsFec->preparer($dossier,$apercu,$missionsFec->recommande($dossier));
                    });
                    $this->addFlash('success','Synthèse FEC enregistrée. Vérifiez les données juridiques avant toute génération d’acte.');
                    if ($bilan !== null) { $this->addFlash('success',FecMissions::message($bilan)); }
                    if (count($bilan['missions'] ?? []) === 1) { return $this->redirectToRoute('app_mission_show',['id'=>$bilan['missions'][0]->getId()],303); }
                    return $this->redirectToRoute('app_dossier_fec',['id'=>$dossier->getId(),'exercice'=>$apercu['cloture']],303);
                }
            } catch (\InvalidArgumentException $e) { $form->addError(new FormError($e->getMessage())); }
        }
        $exercices = $em->getRepository(FecSynthese::class)->createQueryBuilder('f')->select('f.cloture')->andWhere('f.dossier = :d')->setParameter('d',$dossier)->orderBy('f.cloture','DESC')->getQuery()->getArrayResult();
        $choisi = $request->query->get('exercice');
        $dates = array_map(static fn(array $e): string => $e['cloture']->format('Y-m-d'), $exercices);
        if (!$choisi || !in_array($choisi,$dates,true)) { $choisi=$dates[0] ?? null; }
        $enregistre = $choisi ? $em->getRepository(FecSynthese::class)->findOneBy(['dossier'=>$dossier,'cloture'=>new \DateTimeImmutable($choisi)]) : null;
        return $this->render('dossier/fec.html.twig',['dossier'=>$dossier,'form'=>$form,'apercu'=>$apercu,'synthese'=>$apercu ?? $enregistre?->getDonnees(),'exercices'=>$dates,'exercice'=>$choisi,'modeles_fec'=>$enregistre && !$apercu ? $missionsFec->disponibles($dossier) : [],'recommande_fec'=>$enregistre && !$apercu ? ($missionsFec->recommande($dossier)[0] ?? null)?->getCode() : null], new Response(status: $request->isMethod('POST') && !$form->isValid() ? 422 : 200));
    }

    #[Route('/dossiers/{id}/fec/missions', name:'app_dossier_fec_missions', requirements:['id'=>'\d+'], methods:['POST'])]
    public function missions(Dossier $dossier, Request $request, EntityManagerInterface $em, FecMissions $missionsFec): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $date = (string) $request->request->get('exercice','');
        if (!$this->isCsrfTokenValid('fec-missions-'.$dossier->getId().'-'.$date,(string) $request->request->get('_token'))) { throw $this->createAccessDeniedException('Jeton invalide.'); }
        $cloture = \DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if (!$cloture || $cloture->format('Y-m-d') !== $date) { throw $this->createNotFoundException('Exercice invalide.'); }
        $choix = $request->request->all('modeles');
        $bilan = $em->wrapInTransaction(function () use ($em,$dossier,$cloture,$choix,$missionsFec): array {
            $em->refresh($dossier,LockMode::PESSIMISTIC_WRITE);
            $fiche = $em->getRepository(FecSynthese::class)->findOneBy(['dossier'=>$dossier,'cloture'=>$cloture]);
            if (!$fiche || ($fiche->getDonnees()['siren'] ?? null) !== $dossier->getSiren()) { throw $this->createNotFoundException('Synthèse FEC introuvable.'); }
            $modeles = array_values(array_filter($missionsFec->disponibles($dossier),static fn($m): bool => in_array($m->getCode(),$choix,true)));
            return $missionsFec->preparer($dossier,$fiche->getDonnees(),$modeles);
        });
        $this->addFlash('success',FecMissions::message($bilan));
        if (count($bilan['missions']) === 1) { return $this->redirectToRoute('app_mission_show',['id'=>$bilan['missions'][0]->getId()],303); }
        return $this->redirectToRoute('app_dossier_show',['id'=>$dossier->getId()],303);
    }

    #[Route('/missions/{id}/fec', name:'app_mission_fec_completer', requirements:['id'=>'\d+'], methods:['GET','POST'])]
    public function completer(Mission $mission, Request $request, EntityManagerInterface $em, Chronologie $chronologie): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $dossier = $mission->getDossier();
        $modele = $mission->getModele();
        if (!$dossier || !$modele || $mission->getStatut()->estClos()) { throw $this->createNotFoundException('Mission non modifiable.'); }
        $r = $mission->getReponses();
        $dateExistante = $r['_fec_source']['cloture'] ?? (\App\Service\ParcoursAnnuel::actif($modele) ? ($r['exercice_clos'] ?? null) : null);
        $choix = [];
        foreach ($em->getRepository(FecSynthese::class)->findBy(['dossier'=>$dossier],['cloture'=>'DESC']) as $fiche) {
            $date = $fiche->getCloture()->format('Y-m-d');
            if (($fiche->getDonnees()['siren'] ?? null) !== $dossier->getSiren() || ($dateExistante && $date !== $dateExistante)) { continue; }
            $choix[$fiche->getCloture()->format('d/m/Y')] = $date;
        }
        $form = $this->createFormBuilder()->add('exercice',ChoiceType::class,['label'=>'Exercice FEC à utiliser','choices'=>$choix,'placeholder'=>'Choisir un exercice','constraints'=>[new Assert\NotBlank()], 'data'=>count($choix)===1 ? reset($choix) : null])
            ->add('save',SubmitType::class,['label'=>'Compléter les champs vides'])->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $date = $form->get('exercice')->getData();
            $bilan = $em->wrapInTransaction(function () use ($em,$mission,$dossier,$date,$chronologie): array {
                // Même ordre de verrous que l’import d’un dossier.
                $em->refresh($dossier,LockMode::PESSIMISTIC_WRITE);
                $em->refresh($mission,LockMode::PESSIMISTIC_WRITE);
                if ($mission->getStatut()->estClos() || !$mission->getModele()) { return ['erreur'=>'Mission non modifiable.']; }
                $fiche = $em->getRepository(FecSynthese::class)->findOneBy(['dossier'=>$dossier,'cloture'=>new \DateTimeImmutable($date)]);
                if (!$fiche || ($fiche->getDonnees()['siren'] ?? null) !== $dossier->getSiren()) { return ['erreur'=>'FEC absent ou SIREN incohérent.']; }
                $fec = $fiche->getDonnees(); $r = $mission->getReponses();
                $source = $r['_fec_source'] ?? [];
                $annuel = \App\Service\ParcoursAnnuel::actif($mission->getModele());
                if ((!empty($source['cloture']) && $source['cloture'] !== $date) || ($annuel && !empty($r['exercice_clos']) && $r['exercice_clos'] !== $date)) { return ['erreur'=>'L’exercice ne correspond pas à celui déjà renseigné.']; }
                if (!empty($source['sha256']) && $source['sha256'] !== $fec['sha256']) { return ['erreur'=>'Le FEC de cet exercice a été remplacé. Vérifiez le questionnaire manuellement avant d’utiliser une nouvelle version.']; }
                $fusion = FecMissions::completerVides($r,FecMissions::propositions($dossier,$mission->getModele(),$fec));
                $nb = 0;
                foreach ($fusion as $cle=>$valeur) { if (!str_starts_with($cle,'_') && (!array_key_exists($cle,$r) || $r[$cle] !== $valeur)) { ++$nb; } }
                if ($fusion !== $r) {
                    $mission->setReponses($fusion); $mission->touch();
                    $chronologie->log($mission,'Préremplissage FEC demandé : '.$nb.' champ(s) complété(s). Les valeurs saisies et les actes enregistrés sont conservés.');
                }
                return ['nombre'=>$nb];
            });
            if (isset($bilan['erreur'])) { $form->addError(new FormError($bilan['erreur'])); }
            else {
                $this->addFlash('success',$bilan['nombre'].' champ(s) complété(s). Les actes déjà enregistrés restent inchangés ; actualisez-les après contrôle du questionnaire.');
                return $this->redirectToRoute('app_mission_show',['id'=>$mission->getId()],303);
            }
        }
        return $this->render('mission/fec_completer.html.twig',['mission'=>$mission,'onglet'=>'questionnaire','form'=>$form,'disponibles'=>count($choix)],new Response(status:$form->isSubmitted() ? 422 : 200));
    }

}
