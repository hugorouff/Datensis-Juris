<?php

namespace App\Controller;

use App\Entity\Dossier;
use App\Entity\Fiche;
use App\Entity\Acte;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\User;
use App\Enum\MissionStatut;
use App\Form\DossierType;
use App\Service\PreferencesCabinet;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/dossiers')]
class DossierController extends AbstractController
{
    private const PAR_PAGE = 25;

    #[Route('', name: 'app_dossier_index', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $sort = (string) $request->query->get('sort', 'updatedAt');
        $dir = $request->query->get('dir') === 'asc' ? 'asc' : 'desc';
        $page = max(1, $request->query->getInt('page', 1));

        if (!in_array($sort, ['raisonSociale', 'siren', 'updatedAt'], true)) {
            $sort = 'updatedAt';
        }

        $qb = $em->getRepository(Dossier::class)->createQueryBuilder('d')
            ->leftJoin('d.collaborateurs', 'c')->addSelect('c')
            ->orderBy('d.'.$sort, strtoupper($dir))
            ->setFirstResult(($page - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE);

        if ($q !== '') {
            $or = $qb->expr()->orX('LOWER(d.raisonSociale) LIKE :q');
            $qb->setParameter('q', '%'.mb_strtolower($q).'%');

            $chiffres = preg_replace('/\D/', '', $q);
            if ($chiffres !== '') {
                $or->add('d.siren LIKE :siren');
                $qb->setParameter('siren', '%'.$chiffres.'%');
            }
            if (ctype_digit($q)) {
                $or->add('d.id = :id');
                $qb->setParameter('id', (int) $q);
            }
            $qb->andWhere($or);
        }

        $paginator = new Paginator($qb, true);
        $total = count($paginator);

        return $this->render('dossier/index.html.twig', [
            'dossiers' => $paginator,
            'total' => $total,
            'pages' => max(1, (int) ceil($total / self::PAR_PAGE)),
            'page' => $page,
            'q' => $q,
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    #[Route('/export.csv', name: 'app_dossier_export', methods: ['GET'])]
    public function export(EntityManagerInterface $em): StreamedResponse
    {
        $dossiers = $em->getRepository(Dossier::class)->findBy([], ['raisonSociale' => 'ASC']);

        $response = new StreamedResponse(static function () use ($dossiers): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Raison sociale', 'Forme', 'SIREN', 'Capital', 'Adresse', 'CP', 'Ville', 'Représentant', 'Mis à jour'], ';', '"', '');
            foreach ($dossiers as $d) {
                fputcsv($out, [
                    $d->getRaisonSociale(), $d->getFormeJuridique(), $d->getSiren(), $d->getCapital(),
                    $d->getAdresse(), $d->getCodePostal(), $d->getVille(), $d->getRepresentantLegal(),
                    $d->getUpdatedAt()->format('d/m/Y H:i'),
                ], ';', '"', '');
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=utf-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="dossiers-'.date('Y-m-d').'.csv"');

        return $response;
    }

    #[Route('/nouveau', name: 'app_dossier_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em, PreferencesCabinet $preferences, \App\Service\FecMissions $missionsFec): Response
    {
        if (!$this->isGranted('ADMIN_JURIDIQUE') && !$this->isGranted('ROLE_CHEF_CABINET')) { throw $this->createAccessDeniedException(); }
        $session = $request->getSession();
        $token = (string) $request->query->get('fec', '');
        $draft = $session->get('fec_creation');
        $fec = null;
        if ($token !== '') {
            if (!is_array($draft) || !hash_equals($draft['token'], $token) || $draft['expires'] < time() || $draft['user'] !== $this->getUser()->getUserIdentifier()) {
                $this->addFlash('warning', 'Import FEC expiré ou indisponible. Analysez à nouveau le fichier.');
                return $this->redirectToRoute('app_outils_fec');
            }
            $fec = $draft['data'];
        }
        $dossier = new Dossier();
        $preferences->appliquerDossier($dossier);
        if ($this->getUser() instanceof User) {
            $dossier->addCollaborateur($this->getUser());
        }
        if ($fec !== null) {
            $dossier->setSiren($fec['siren']);
            $dossier->setDateCloture(new \DateTimeImmutable($fec['cloture']));
            $capital = $fec['indicateurs']['capital_101'] ?? null;
            if (is_int($capital) && $capital > 0) { $dossier->setCapital(number_format($capital / 100, 2, '.', '')); }
            $identite = $fec['identite_publique'] ?? [];
            foreach (['raison_sociale'=>'setRaisonSociale','forme_juridique'=>'setFormeJuridique','adresse'=>'setAdresse','code_postal'=>'setCodePostal','ville'=>'setVille','representant_legal'=>'setRepresentantLegal'] as $champ=>$setter) {
                if (!empty($identite[$champ])) { $dossier->$setter($identite[$champ]); }
            }
        }
        // Le formulaire métier conserve ses contrôles et les autorisations existantes.
        $form = $this->createForm(DossierType::class, $dossier, ['gerer_acces' => $this->isGranted('ADMIN_JURIDIQUE'), 'action'=>$this->generateUrl('app_dossier_new', $token !== '' ? ['fec'=>$token] : [])]);
        if ($fec !== null) {
            $form->add('creer_missions_fec', \Symfony\Component\Form\Extension\Core\Type\CheckboxType::class, [
                'mapped'=>false,'required'=>false,'data'=>true,'priority'=>1,
                'label'=>'Créer automatiquement la mission annuelle adaptée et ses projets de documents',
                'help'=>'Les projets restent à contrôler. Aucun acte n’est signé ni transmis automatiquement.']);
        }
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($fec !== null && ($dossier->getSiren() !== $fec['siren'] || $dossier->getDateCloture()?->format('Y-m-d') !== $fec['cloture'])) {
                $form->addError(new \Symfony\Component\Form\FormError('Le SIREN et la clôture doivent correspondre au FEC importé.'));
            } else {
                $em->persist($dossier);
                $bilan = null;
                if ($fec !== null) {
                    $fiche = new \App\Entity\FecSynthese($dossier, new \DateTimeImmutable($fec['cloture']));
                    $fiche->setDonnees($fec);
                    $em->persist($fiche);
                    if ($form->get('creer_missions_fec')->getData()) {
                        $modeles = $missionsFec->recommande($dossier);
                        if ($modeles) { $bilan = $missionsFec->preparer($dossier,$fec,$modeles); }
                        else { $this->addFlash('warning','Aucun modèle annuel spécifique disponible pour cette forme. Choisissez les missions depuis la synthèse FEC.'); }
                    }
                }
                $em->flush();
                if ($bilan !== null) { $this->addFlash('success', \App\Service\FecMissions::message($bilan)); }
                if ($fec !== null) { $session->remove('fec_creation'); }
                $this->addFlash('success', $fec !== null ? 'Dossier créé et synthèse FEC enregistrée. Vérifiez les données avant génération des actes.' : 'Dossier créé sans FEC. Vous pouvez l’importer ultérieurement.');
                if (count($bilan['missions'] ?? []) === 1) { return $this->redirectToRoute('app_mission_show',['id'=>$bilan['missions'][0]->getId()],303); }
                return $this->redirectToRoute('app_dossier_fec', ['id' => $dossier->getId()], 303);
            }
        }
        return $this->render('dossier/form.html.twig', ['form' => $form, 'dossier' => null, 'fec_creation'=>$fec], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    /** Onglet « Missions » : liste filtrable des missions du dossier. */
    #[Route('/{id}', name: 'app_dossier_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Request $request, Dossier $dossier, EntityManagerInterface $em): Response
    {
        $filtre = (string) $request->query->get('filtre', 'actives');
        if (!in_array($filtre, ['actives', 'a-completer', 'terminees', 'annulees'], true)) {
            $filtre = 'actives';
        }
        $q = trim((string) $request->query->get('q', ''));
        $modeleId = $request->query->getInt('modele');

        $compte = ['actives' => 0, 'a-completer' => 0, 'terminees' => 0, 'annulees' => 0];
        foreach ($dossier->getMissions() as $m) {
            if ($m->getStatut() !== MissionStatut::ANNULEE) {
                ++$compte['actives'];
            }
            match ($m->getStatut()) {
                MissionStatut::A_COMPLETER => ++$compte['a-completer'],
                MissionStatut::TERMINEE => ++$compte['terminees'],
                MissionStatut::ANNULEE => ++$compte['annulees'],
                default => null,
            };
        }

        $missions = array_values(array_filter(
            $dossier->getMissions()->toArray(),
            static function (Mission $m) use ($filtre, $q, $modeleId): bool {
                $ok = match ($filtre) {
                    'a-completer' => $m->getStatut() === MissionStatut::A_COMPLETER,
                    'terminees' => $m->getStatut() === MissionStatut::TERMINEE,
                    'annulees' => $m->getStatut() === MissionStatut::ANNULEE,
                    default => $m->getStatut() !== MissionStatut::ANNULEE,
                };
                if ($ok && $q !== '') {
                    $ok = mb_stripos($m->getTitre(), $q) !== false;
                }
                if ($ok && $modeleId) {
                    $ok = $m->getModele()?->getId() === $modeleId;
                }

                return $ok;
            },
        ));

        return $this->render('dossier/show.html.twig', [
            'dossier' => $dossier,
            'missions' => $missions,
            'compte' => $compte,
            'filtre' => $filtre,
            'q' => $q,
            'modeleId' => $modeleId,
            'modeles' => $em->getRepository(MissionModele::class)->findBy([], ['nom' => 'ASC']),
        ]);
    }

    /** « Dossier permanent » : fiche d'identité de la société et tous ses documents. */
    #[Route('/{id}/permanent', name: 'app_dossier_permanent', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function permanent(Dossier $dossier, EntityManagerInterface $em): Response
    {
        return $this->render('dossier/permanent.html.twig', [
            'dossier' => $dossier,
            'fiches' => $em->getRepository(Fiche::class)->findBy(['dossier' => $dossier], ['libelle' => 'ASC']),
            'actes' => $em->getRepository(Acte::class)->findBy(['dossier' => $dossier], ['createdAt' => 'DESC']),
        ]);
    }

    #[Route('/{id}/connecteurs', name: 'app_dossier_connecteurs', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function connecteurs(Dossier $dossier): Response
    {
        return $this->redirectToRoute('app_dossier_show', ['id'=>$dossier->getId()]);
    }

    /** Onglet « Modifier / Supprimer ». */
    #[Route('/{id}/modifier', name: 'app_dossier_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Dossier $dossier, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(DossierType::class, $dossier, ['gerer_acces' => $this->isGranted('ADMIN_JURIDIQUE')]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Dossier mis à jour.');

            return $this->redirectToRoute('app_dossier_edit', ['id' => $dossier->getId()]);
        }

        return $this->render('dossier/form.html.twig', ['form' => $form, 'dossier' => $dossier]);
    }

    #[Route('/{id}/supprimer', name: 'app_dossier_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Dossier $dossier, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ADMIN_JURIDIQUE');
        if ($this->isCsrfTokenValid('delete-dossier-'.$dossier->getId(), (string) $request->request->get('_token'))) {
            if ($em->getRepository(Fiche::class)->count(['dossier' => $dossier]) > 0) {
                $this->addFlash('danger', 'Ce dossier contient des fiches juridiques. Conservez-le ou retirez ses fiches avant suppression.');
                return $this->redirectToRoute('app_dossier_edit', ['id' => $dossier->getId()]);
            }
            $em->remove($dossier);
            $em->flush();
            $this->addFlash('success', 'Dossier supprimé.');
        }

        return $this->redirectToRoute('app_dossier_index');
    }
}
