<?php

namespace App\Controller;

use App\Entity\DocumentModele;
use App\Entity\MissionModele;
use App\Form\ChampsFormulaire;
use App\Form\DocumentModeleType;
use App\Form\MissionModeleType;
use App\Service\DocumentGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Administration des types de mission et des modèles de documents. */
#[Route('/modeles')]
#[IsGranted('ADMIN_JURIDIQUE')]
class ModeleController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentGenerator $generator,
    ) {
    }

    #[Route('', name: 'app_modele_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('modele/index.html.twig', [
            'missions' => $this->em->getRepository(MissionModele::class)->findBy([], ['nom' => 'ASC']),
            'documents' => $this->em->getRepository(DocumentModele::class)->findBy([], ['titre' => 'ASC']),
        ]);
    }

    #[Route('/documents/nouveau', name: 'app_modele_doc_new', methods: ['GET', 'POST'])]
    public function docNew(Request $request): Response
    {
        return $this->docFormulaire($request, new DocumentModele(), 'Nouveau modèle de document');
    }

    #[Route('/documents/{id}', name: 'app_modele_doc_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function docEdit(Request $request, DocumentModele $modele): Response
    {
        return $this->docFormulaire($request, $modele, 'Modifier le modèle de document');
    }

    #[Route('/missions/nouveau', name: 'app_modele_mission_new', methods: ['GET', 'POST'])]
    public function missionNew(Request $request): Response
    {
        return $this->missionFormulaire($request, new MissionModele(), 'Nouveau type de mission');
    }

    #[Route('/missions/{id}', name: 'app_modele_mission_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function missionEdit(Request $request, MissionModele $modele): Response
    {
        return $this->missionFormulaire($request, $modele, 'Modifier le type de mission');
    }

    private function docFormulaire(Request $request, DocumentModele $modele, string $titre): Response
    {
        $form = $this->createForm(DocumentModeleType::class, $modele);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $erreurs = [
                'contenu' => $this->generator->valider($modele->getContenu()),
                'titre' => $this->generator->valider($modele->getTitre()),
            ];
            foreach (array_filter($erreurs) as $champ => $message) {
                $form->get($champ)->addError(new FormError('Erreur dans le texte : '.$message));
            }
            if (!array_filter($erreurs)) {
                $this->em->persist($modele);
                $this->em->flush();
                $this->addFlash('success', 'Modèle enregistré.');

                return $this->redirectToRoute('app_modele_index');
            }
        }

        return $this->render('modele/form.html.twig', ['form' => $form, 'titre' => $titre, 'aide' => 'document']);
    }

    private function missionFormulaire(Request $request, MissionModele $modele, string $titre): Response
    {
        $form = $this->createForm(MissionModeleType::class, $modele);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $erreurs = $this->verifier($modele);
            foreach ($erreurs as $champ => $message) {
                $form->get($champ)->addError(new FormError($message));
            }
            if (!$erreurs) {
                $this->em->persist($modele);
                $this->em->flush();
                $this->addFlash('success', 'Type de mission enregistré.');

                return $this->redirectToRoute('app_modele_index');
            }
        }

        return $this->render('modele/form.html.twig', ['form' => $form, 'titre' => $titre, 'aide' => 'mission']);
    }

    /** @return array<string, string> champ du formulaire => message */
    private function verifier(MissionModele $modele): array
    {
        $erreurs = [];

        $noms = [];
        foreach ($modele->getQuestionnaire() as $i => $champ) {
            $nom = (string) ($champ['name'] ?? '');
            $type = (string) ($champ['type'] ?? 'text');
            if (!preg_match('/^[a-z0-9_]+$/', $nom)) {
                $erreurs['questionnaire'] = sprintf('Champ n°%d : "name" obligatoire (minuscules, chiffres, underscores).', $i + 1);
                break;
            }
            if (isset($noms[$nom])) {
                $erreurs['questionnaire'] = sprintf('Le nom de champ "%s" est utilisé deux fois.', $nom);
                break;
            }
            if (!in_array($type, ChampsFormulaire::TYPES, true)) {
                $erreurs['questionnaire'] = sprintf('Champ "%s" : type "%s" inconnu.', $nom, $type);
                break;
            }
            if ($type === 'lignes') {
                $colonnes = (array) ($champ['colonnes'] ?? []);
                if ($colonnes === []) {
                    $erreurs['questionnaire'] = sprintf('Champ "%s" : un champ « lignes » doit avoir une liste "colonnes".', $nom);
                    break;
                }
                foreach ($colonnes as $col) {
                    $nomCol = (string) ($col['name'] ?? '');
                    $typeCol = (string) ($col['type'] ?? 'text');
                    if (!preg_match('/^[a-z0-9_]+$/', $nomCol) || !in_array($typeCol, ['text', 'textarea', 'date', 'number', 'choice'], true)) {
                        $erreurs['questionnaire'] = sprintf('Champ "%s" : colonne invalide (name en minuscules/underscores ; type text, textarea, date, number ou choice).', $nom);
                        break 2;
                    }
                }
            }
            $noms[$nom] = $type;
        }

        if (!isset($erreurs['questionnaire'])) {
            $codes = array_map(static fn (DocumentModele $d) => $d->getCode(), $this->em->getRepository(DocumentModele::class)->findAll());
            foreach ($modele->getDocuments() as $i => $def) {
                $code = (string) ($def['modele'] ?? '');
                if (!in_array($code, $codes, true)) {
                    $erreurs['documents'] = sprintf('Document n°%d : le modèle "%s" n’existe pas.', $i + 1, $code);
                    break;
                }
                if (!empty($def['par']) && !in_array($noms[(string) $def['par']] ?? '', ['personne', 'personnes'], true)) {
                    $erreurs['documents'] = sprintf('Document n°%d : "par" doit désigner un champ de type personne ou personnes du questionnaire.', $i + 1);
                    break;
                }
            }
        }

        return $erreurs;
    }
}
