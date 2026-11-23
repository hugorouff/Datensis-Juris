<?php

namespace App\Controller;

use App\Entity\Document;
use App\Entity\Mission;
use App\Service\Chronologie;
use App\Service\DocumentExporter;
use App\Service\DocumentGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DocumentController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Chronologie $chronologie,
    ) {
    }

    /** « Modifier » : éditeur visuel du texte du document. */
    #[Route('/documents/{id}/modifier', name: 'app_document_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Document $document): Response
    {
        $mission = $document->getMission();

        if ($request->isMethod('POST') && $this->isCsrfTokenValid('document-'.$document->getId(), (string) $request->request->get('_token'))) {
            $document->setContenu($this->assainir((string) $request->request->get('contenu')))->setModifie(true);
            $mission?->touch();
            if ($mission) {
                $this->chronologie->log($mission, 'Document modifié : '.$document->getTitre());
            }
            $this->em->flush();
            $this->addFlash('success', 'Document enregistré.');

            return $this->redirectToRoute('app_mission_onglet', ['id' => $mission?->getId(), 'onglet' => 'documents']);
        }

        return $this->render('document/edit.html.twig', ['document' => $document, 'mission' => $mission]);
    }

    #[Route('/documents/{id}/pdf', name: 'app_document_pdf', requirements: ['id' => '\d+'])]
    public function pdf(Document $document, DocumentExporter $exporter): Response
    {
        return $this->fichier($exporter->pdf($document), 'application/pdf', $exporter->nomFichier($document, 'pdf'), HeaderUtils::DISPOSITION_INLINE);
    }

    #[Route('/documents/{id}/docx', name: 'app_document_docx', requirements: ['id' => '\d+'])]
    public function docx(Document $document, DocumentExporter $exporter): Response
    {
        return $this->fichier(
            $exporter->docx($document),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $exporter->nomFichier($document, 'docx'),
            HeaderUtils::DISPOSITION_ATTACHMENT,
        );
    }

    #[Route('/documents/{id}/html', name: 'app_document_html', requirements: ['id' => '\\d+'], methods: ['GET'])]
    public function html(Document $document, DocumentExporter $exporter): Response
    {
        return $this->fichier($exporter->html($document), 'text/html; charset=UTF-8', $exporter->nomFichier($document, 'html'), HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    #[Route('/missions/{id}/documents.zip', name: 'app_document_zip', requirements: ['id' => '\d+'])]
    public function zip(Mission $mission, DocumentExporter $exporter): Response
    {
        if ($mission->getDocuments()->isEmpty()) {
            $this->addFlash('danger', 'Cette mission ne contient aucun document.');

            return $this->redirectToRoute('app_mission_onglet', ['id' => $mission->getId(), 'onglet' => 'documents']);
        }

        $nom = sprintf('%s - %s.zip', $mission->getDossier()?->getRaisonSociale(), $mission->getTitre());

        return $this->fichier($exporter->zip($mission), 'application/zip', $nom, HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    /** Régénère les documents ; ceux modifiés à la main sont conservés. */
    #[Route('/missions/{id}/documents/regenerer', name: 'app_document_regenerer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function regenerer(Request $request, Mission $mission, DocumentGenerator $generator): Response
    {
        if ($this->isCsrfTokenValid('regenerer-'.$mission->getId(), (string) $request->request->get('_token'))) {
            $n = $generator->generer($mission);
            $this->chronologie->log($mission, sprintf('Documents régénérés (%d)', $n));
            $mission->touch();
            $this->em->flush();
            $this->addFlash('success', sprintf('%d document(s) régénéré(s). Les documents modifiés à la main ont été conservés.', $n));
        }

        return $this->redirectToRoute('app_mission_onglet', ['id' => $mission->getId(), 'onglet' => 'documents']);
    }

    private function fichier(string $contenu, string $type, string $nom, string $disposition): Response
    {
        $nom = str_replace(['/', '\\'], '-', $nom);
        $reponse = new Response($contenu);
        $reponse->headers->set('Content-Type', $type);
        $reponse->headers->set('Cache-Control', 'private, no-store');
        $reponse->headers->set('Content-Disposition', HeaderUtils::makeDisposition($disposition, $nom, $this->ascii($nom)));

        return $reponse;
    }

    private function ascii(string $nom): string
    {
        $ascii = (string) preg_replace('/[^A-Za-z0-9._ -]+/', '_', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom));

        return $ascii !== '' ? $ascii : 'document';
    }

    /** Nettoie le HTML issu de l'éditeur : garde la mise en forme, retire scripts et attributs dangereux. */
    private function assainir(string $html): string
    {
        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowAttribute('class', '*')
            ->allowAttribute('style', '*');

        return (new HtmlSanitizer($config))->sanitize($html);
    }
}
