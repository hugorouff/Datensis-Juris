<?php

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Dossier;
use App\Entity\FecSynthese;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\Suivi;
use App\Enum\MissionStatut;
use App\Enum\SuiviType;
use App\Form\ChampsFormulaire;
use App\Service\Chronologie;
use App\Service\DocumentGenerator;
use App\Service\QuestionnaireCatalogue;
use App\Service\QuestionnaireSci;
use App\Service\ParcoursAnnuel;
use App\Service\AffectationResultat;
use App\Service\DocumentExporter;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;

class MissionController extends AbstractController
{
    private const ONGLETS = 'questionnaire|documents|signatures|formalites|archivage|chronologie';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Chronologie $chronologie,
        private readonly DocumentGenerator $generator,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** « Nouvelle mission » : choix du type de mission. */
    #[Route('/dossiers/{id}/missions/nouvelle', name: 'app_mission_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function new(Request $request, Dossier $dossier): Response
    {
        $fecChoix = [];
        foreach ($this->em->getRepository(FecSynthese::class)->createQueryBuilder('f')->select('f.cloture')->andWhere('f.dossier = :d')->setParameter('d',$dossier)->orderBy('f.cloture','DESC')->getQuery()->getArrayResult() as $e) {
            $fecChoix[$e['cloture']->format('d/m/Y')] = $e['cloture']->format('Y-m-d');
        }
        $form = $this->createFormBuilder()
            ->add('modele', EntityType::class, [
                'label' => 'Type de mission',
                'class' => MissionModele::class,
                'choice_label' => 'nom',
                'expanded' => true,
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('m')->andWhere('m.actif = true')->orderBy('m.nom', 'ASC'),
                'constraints' => [new NotBlank(message: 'Choisissez un type de mission.')],
            ])
            ->add('echeance', DateType::class, ['label' => 'Échéance (facultatif)', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('fec', ChoiceType::class, ['label'=>'Préremplir une mission annuelle depuis le FEC (facultatif)','choices'=>$fecChoix,'required'=>false,'placeholder'=>'Automatique si un seul FEC (mission annuelle)','help'=>'Si plusieurs FEC existent, choisissez l’exercice exact. Si un seul existe, il est utilisé automatiquement pour une mission annuelle.'])
            ->add('save', SubmitType::class, ['label' => 'Créer la mission'])
            ->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var MissionModele $modele */
            $modele = $form->get('modele')->getData();

            $mission = (new Mission())
                ->setDossier($dossier)
                ->setModele($modele)
                ->setType($modele->getCategorie())
                ->setTitre($modele->getNom())
                ->setEcheance($form->get('echeance')->getData())
                ->setStatut($modele->getQuestionnaire() === [] ? MissionStatut::EN_COURS : MissionStatut::A_COMPLETER);
            if ($date = ($form->get('fec')->getData() ?: (ParcoursAnnuel::actif($modele) && count($fecChoix) === 1 ? reset($fecChoix) : null))) {
                if (!ParcoursAnnuel::actif($modele)) {
                    $form->get('fec')->addError(new \Symfony\Component\Form\FormError('Le préremplissage FEC est réservé aux missions annuelles.'));
                    return $this->render('mission/new.html.twig',['form'=>$form,'dossier'=>$dossier,'fec_disponibles'=>count($fecChoix)],new Response(status:422));
                }
                $fec = $this->em->getRepository(FecSynthese::class)->findOneBy(['dossier'=>$dossier,'cloture'=>new \DateTimeImmutable($date)]);
                if (!$fec || ($fec->getDonnees()['siren'] ?? null) !== $dossier->getSiren()) {
                    $form->get('fec')->addError(new \Symfony\Component\Form\FormError('FEC absent ou SIREN incohérent.'));
                    return $this->render('mission/new.html.twig',['form'=>$form,'dossier'=>$dossier,'fec_disponibles'=>count($fecChoix)],new Response(status:422));
                }
                $mission->setReponses(\App\Service\FecQuestionnaire::proposer($fec->getDonnees(),QuestionnaireCatalogue::champs($modele)));
                $this->addFlash('warning','Montants FEC préremplis : contrôlez-les sur les comptes annuels avant de générer ou signer les actes.');
            }
            $mission->setReponses(\App\Service\DossierQuestionnaire::proposer($dossier, QuestionnaireCatalogue::champs($modele), $mission->getReponses()));
            $this->em->persist($mission);
            $this->chronologie->log($mission, 'Mission créée : '.$modele->getNom());

            if ($modele->getQuestionnaire() === []) {
                $n = $this->generator->generer($mission);
                if ($n > 0) {
                    $this->chronologie->log($mission, sprintf('%d document(s) généré(s)', $n));
                }
            }
            $dossier->touch();
            $this->em->flush();

            return $this->redirectToRoute('app_mission_show', ['id' => $mission->getId()]);
        }

        return $this->render('mission/new.html.twig', ['form' => $form, 'dossier' => $dossier, 'fec_disponibles'=>count($fecChoix)]);
    }

    /** Redirige vers l'onglet utile : questionnaire si à compléter, sinon documents. */
    #[Route('/missions/{id}', name: 'app_mission_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Mission $mission): Response
    {
        $onglet = $mission->getStatut() === MissionStatut::A_COMPLETER && $mission->aUnQuestionnaire() ? 'questionnaire' : 'documents';

        return $this->redirectToRoute('app_mission_onglet', ['id' => $mission->getId(), 'onglet' => $onglet]);
    }

    #[Route('/missions/{id}/{onglet}', name: 'app_mission_onglet', requirements: ['id' => '\d+', 'onglet' => self::ONGLETS], methods: ['GET', 'POST'])]
    public function onglet(Request $request, Mission $mission, string $onglet): Response
    {
        return match ($onglet) {
            'questionnaire' => $this->questionnaire($request, $mission),
            'documents' => $this->render('mission/documents.html.twig', [
                'mission' => $mission,
                'onglet' => $onglet,
                'groupes' => $this->grouper($mission),
            ]),
            'chronologie' => $this->render('mission/chronologie.html.twig', ['mission' => $mission, 'onglet' => $onglet]),
            default => $this->suivis($request, $mission, $onglet),
        };
    }

    #[Route('/missions/{id}/statut', name: 'app_mission_statut', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function statut(Request $request, Mission $mission): Response
    {
        $statut = MissionStatut::tryFrom((string) $request->request->get('statut'));

        if ($statut && $this->isCsrfTokenValid('mission-'.$mission->getId(), (string) $request->request->get('_token'))) {
            $mission->setStatut($statut);
            $mission->touch();
            $this->chronologie->log($mission, 'Statut modifié : '.$statut->label());
            $this->em->flush();
        }

        return $this->redirectToRoute('app_mission_show', ['id' => $mission->getId()]);
    }

    private function questionnaire(Request $request, Mission $mission): Response
    {
        $champs = QuestionnaireCatalogue::champs($mission->getModele());
        $brouillon = $request->query->getBoolean('brouillon');
        $estSci = $mission->getModele()?->getCode() === QuestionnaireSci::CODE;
        $parcours = ParcoursAnnuel::actif($mission->getModele());
        $etapes = ParcoursAnnuel::etapes($mission->getModele());
        $initiales = \App\Service\DossierQuestionnaire::proposer($mission->getDossier(), $champs, $parcours ? ParcoursAnnuel::preRemplir($mission) : $mission->getReponses());
        $initiales = (new \App\Service\PreferencesCabinet($this->em))->appliquerQuestionnaire($initiales);
        $analyse = $parcours ? AffectationResultat::analyser($initiales) : null;
        $erreursSci = [];
        if ($champs === []) {
            return $this->render('mission/questionnaire.html.twig', ['mission' => $mission, 'onglet' => 'questionnaire', 'form' => null]);
        }

        foreach ($champs as $champ) {
            if (!in_array($champ['type'] ?? '', ['personne', 'personnes'], true)) { continue; }
            $ids = array_values(array_unique(array_filter((array) ($initiales[$champ['name']] ?? []))));
            if ($ids && count($this->em->getRepository(\App\Entity\Fiche::class)->findBy(['id'=>$ids, 'dossier'=>$mission->getDossier()])) !== count($ids)) {
                $this->addFlash('danger', 'Des contacts historiques ne sont pas rattachés à cette société. Demandez à un administrateur de vérifier le répertoire avant de modifier le questionnaire.');
                return $this->redirectToRoute('app_dossier_permanent', ['id'=>$mission->getDossier()->getId()]);
            }
        }
        $builder = $this->createFormBuilder(ChampsFormulaire::versFormulaire($this->em, $champs, $initiales, $mission->getDossier()));
        foreach ($champs as $champ) {
            if ($brouillon || $parcours) { $champ['required'] = false; }
            ChampsFormulaire::ajouter($builder, $champ, true, $mission->getDossier());
        }
        $builder->add('save', SubmitType::class, ['label' => 'Enregistrer et générer les documents']);
        $form = $builder->getForm();

        // Regroupe les champs par "section" (le titre d'une section vaut jusqu'à la suivante)
        $sections = [];
        $courante = '';
        foreach ($champs as $champ) {
            if (isset($champ['section'])) {
                $courante = (string) $champ['section'];
            }
            if (!empty($champ['name'])) {
                $sections[$courante][] = (string) $champ['name'];
            }
        }
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($brouillon) {
                $reponses = array_replace($mission->getReponses(), ChampsFormulaire::versStockage($champs, (array) $form->getData()));
                $reponses['_etapes_vues'] = array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $request->request->get('etapes_vues', '')), 'strlen'))));
                $reponses['_etape'] = max(0, min(count($sections) - 1, $request->request->getInt('etape', 0)));
                $mission->setReponses($reponses);
                $mission->touch();
                $this->em->flush();

                $analyse = $parcours ? AffectationResultat::analyser($reponses) : null;
                return $this->json(['analyse' => $analyse, 'fragmentsAffectation' => $analyse ? $this->fragmentsAffectation($analyse) : [], 'saved' => true, 'at' => $mission->getUpdatedAt()->format('H:i:s'), 'erreurs' => $estSci ? QuestionnaireSci::erreurs($reponses) : [], 'ecart' => $analyse && $analyse['ecart'] !== null ? $analyse['ecart'] / 100 : null, 'progression' => ParcoursAnnuel::progression($etapes, $reponses)]);
            }
            $reponses = array_replace($mission->getReponses(), ChampsFormulaire::versStockage($champs, (array) $form->getData()));
            $analyse = $parcours ? AffectationResultat::analyser($reponses) : null;
            $erreursSci = array_values(array_unique(array_merge($estSci ? QuestionnaireSci::erreurs($reponses) : [], $analyse['erreurs'] ?? [])));
            if ($erreursSci !== []) {
                $mission->setReponses($reponses);
                $mission->touch();
                $this->em->flush();
                return $this->render('mission/questionnaire.html.twig', ['mission' => $mission, 'onglet' => 'questionnaire', 'form' => $form, 'sections' => $sections, 'etapesSci' => $etapes, 'progression' => ParcoursAnnuel::progression($etapes, $initiales), 'analyse' => $analyse, 'erreursSci' => $erreursSci], new Response(status: 422));
            }
            $premiere = $mission->getStatut() === MissionStatut::A_COMPLETER;
            $mission->setReponses($reponses);
            if ($premiere) {
                $mission->setStatut(MissionStatut::EN_COURS);
            }

            $n = $this->generator->generer($mission);
            $this->chronologie->log($mission, ($premiere ? 'Questionnaire complété' : 'Questionnaire modifié').sprintf(' – %d document(s) généré(s)', $n));
            $mission->touch();
            $this->em->flush();

            $this->addFlash('success', 'Questionnaire enregistré, documents générés.');

            return $this->redirectToRoute('app_mission_onglet', ['id' => $mission->getId(), 'onglet' => 'documents']);
        }

        if ($brouillon) {
            return $this->json(['saved' => false, 'error' => 'Saisie invalide ou session expirée. Corrigez les champs puis réessayez.'], 422);
        }

        return $this->render('mission/questionnaire.html.twig', ['mission' => $mission, 'onglet' => 'questionnaire', 'form' => $form, 'sections' => $sections, 'etapesSci' => $etapes, 'progression' => ParcoursAnnuel::progression($etapes, $initiales), 'analyse' => $analyse, 'erreursSci' => $erreursSci]);
    }

    #[Route('/missions/{id}/apercu.pdf', name: 'app_mission_apercu', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function apercu(Request $request, Mission $mission, DocumentExporter $exporter): Response
    {
        $cle = (string) $request->query->get('document', '');
        if ($cle !== '') {
            $projets = $this->generator->projets($mission);
            $doc = $projets[$cle] ?? throw $this->createNotFoundException('Ce document ne fait pas partie de la mission.');
            return new Response($exporter->pdf($doc), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="apercu-document.pdf"', 'Cache-Control' => 'private, no-store']);
        }
        $contexte = $this->generator->contexte($mission);
        $document = (new Document())->setMission($mission)->setTitre('Synthèse des informations enregistrées');
        $document->setContenu($this->renderView('pdf/reponses.html.twig', [
            'mission' => $mission,
            'champs' => QuestionnaireCatalogue::champs($mission->getModele()),
            'analyse' => ParcoursAnnuel::actif($mission->getModele()) ? AffectationResultat::analyser($mission->getReponses()) : null,
            'd' => $contexte['d_brut'] ?? $contexte['d'],
            'alertes' => array_merge(\App\Service\CadrageAnnuel::alertes($mission->getReponses()), $mission->getModele()?->getCode() === QuestionnaireSci::CODE ? QuestionnaireSci::erreurs($mission->getReponses()) : []),
        ]));

        return new Response($exporter->pdf($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="informations-enregistrees.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    #[Route('/missions/{id}/apercus.json', name: 'app_mission_apercus', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function apercus(Mission $mission): Response
    {
        $liste = [];
        foreach ($this->generator->projets($mission) as $doc) {
            $liste[] = ['cle' => $doc->getCle(), 'titre' => $doc->getTitre(), 'groupe' => $doc->getGroupe(), 'modifie' => $doc->isModifie()];
        }
        return $this->json(['documents' => $liste], 200, ['Cache-Control' => 'private, no-store']);
    }

    private function fragmentsAffectation(array $analyse): array
    {
        $fragments = [];
        foreach (['analyse', 'reserve', 'distribution', 'reliquat', 'mouvements'] as $bloc) {
            $fragments[$bloc] = $this->renderView('mission/_analyse_affectation.html.twig', ['analyse' => $analyse, 'bloc' => $bloc]);
        }
        return $fragments;
    }

    /** Onglets Signatures, Formalités et Archivage : même mécanique, trois types. */
    private function suivis(Request $request, Mission $mission, string $onglet): Response
    {
        $type = SuiviType::fromOnglet($onglet) ?? throw $this->createNotFoundException();

        $builder = $this->createFormBuilder()
            ->add('libelle', TextType::class, ['label' => $type === SuiviType::SIGNATURE ? 'Document / signataire' : 'Libellé'])
            ->add('statut', ChoiceType::class, ['label' => 'Statut', 'choices' => array_flip($type->statuts())]);

        if ($type !== SuiviType::ARCHIVE) {
            $builder->add('echeance', DateType::class, ['label' => 'Échéance', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable']);
        }
        $builder->add('notes', TextareaType::class, ['label' => 'Notes', 'required' => false, 'attr' => ['rows' => 2]]);
        if ($type === SuiviType::ARCHIVE) {
            $builder->add('fichier', FileType::class, [
                'label' => 'Fichier',
                'constraints' => [new NotBlank(message: 'Choisissez un fichier.'), new File(maxSize: '20M')],
            ]);
        }
        $builder->add('save', SubmitType::class, ['label' => 'Ajouter']);
        $form = $builder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $suivi = (new Suivi($type))
                ->setMission($mission)
                ->setLibelle((string) $form->get('libelle')->getData())
                ->setStatut((string) $form->get('statut')->getData())
                ->setNotes($form->get('notes')->getData());
            if ($form->has('echeance')) {
                $suivi->setEcheance($form->get('echeance')->getData());
            }

            if ($type === SuiviType::ARCHIVE) {
                /** @var UploadedFile $fichier */
                $fichier = $form->get('fichier')->getData();
                $stocke = bin2hex(random_bytes(16));
                $nomOriginal = $fichier->getClientOriginalName();
                $fichier->move($this->projectDir.'/var/archives', $stocke);
                $suivi->setFichier($stocke)->setNomFichier($nomOriginal);
                if ($suivi->getLibelle() === '') {
                    $suivi->setLibelle($nomOriginal);
                }
            }

            $mission->getSuivis()->add($suivi);
            $this->em->persist($suivi);
            $this->chronologie->log($mission, sprintf('%s ajouté(e) : %s', $type->label(), $suivi->getLibelle()));
            $mission->touch();
            $this->em->flush();

            return $this->redirectToRoute('app_mission_onglet', ['id' => $mission->getId(), 'onglet' => $onglet]);
        }

        return $this->render('mission/suivis.html.twig', [
            'mission' => $mission,
            'onglet' => $onglet,
            'type' => $type,
            'suivis' => $mission->getSuivis()->filter(static fn (Suivi $s) => $s->getType() === $type),
            'form' => $form,
        ]);
    }

    /** @return array<string, list<Document>> groupe => documents */
    private function grouper(Mission $mission): array
    {
        $groupes = [];
        foreach ($mission->getDocuments() as $doc) {
            $groupes[$doc->getGroupe()][] = $doc;
        }

        return $groupes;
    }
}
