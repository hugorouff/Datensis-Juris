<?php

namespace App\Service;

use App\Entity\Document;
use App\Entity\Mission;
use App\Entity\EntreeCabinet;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Html;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Environment;

/** Exporte un document en PDF (Dompdf) ou en DOCX (PhpWord), ou toute une mission en ZIP. */
final class DocumentExporter
{
    public function __construct(
        private readonly Environment $twig,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly ?EntityManagerInterface $em = null,
        private readonly ?PreferencesCabinet $preferencesCabinet = null,
    ) {
    }

    public function pdf(Document $doc): string
    {
        $cabinet = $this->preferences();
        $html = $this->html($doc);
        $presence = $this->estPresence($doc);
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Serif');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->setChroot($this->projectDir);

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', $presence && str_starts_with($cabinet['presence_format'], 'paysage') ? 'landscape' : 'portrait');
        $dompdf->loadHtml(TypographieDocument::montantsInsecables($html), 'UTF-8');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $police = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        if ($this->preferencesCabinet?->numeros($doc) ?? ($cabinet['numerotation'] === null || in_array(explode(':', $doc->getCle())[0], (array) $cabinet['numerotation'], true))) {
            $canvas->page_text($canvas->get_width() - 95, $canvas->get_height() - 32, 'Page {PAGE_NUM} / {PAGE_COUNT}', $police, 8, [0.4, 0.4, 0.4]);
        }

        $contenu = $dompdf->output();
        unset($canvas, $dompdf);
        gc_collect_cycles();

        return $contenu;
    }

    public function docx(Document $doc): string
    {
        $phpWord = new PhpWord();
        $atelier = DossierCreation::actif($doc->getMission()?->getModele());
        $preferences = $this->preferences();
        $phpWord->setDefaultFontName($preferences['police'] === 'DejaVu Sans' ? 'Calibri' : 'Cambria');
        $phpWord->setDefaultFontSize(max(8,min(14,(float) $preferences['taille'])));
        $section = $phpWord->addSection(['marginLeft' => 1134, 'marginRight' => 1134, 'marginTop' => 1134, 'marginBottom' => 1134]);
        if ($atelier) {
            $section->addHeader()->addText('DATENSIS  /  ATELIER DES ACTES', ['name' => 'Calibri', 'size' => 9, 'color' => '175C57', 'bold' => true]);
            $section->addFooter()->addText('Dossier de création · projet à valider', ['name' => 'Calibri', 'size' => 8, 'color' => '66736E']);
        }
        if ($preferences['entete']) { $section->addHeader()->addText($preferences['entete'], ['size'=>9]); }
        if ($preferences['pied']) { $section->addFooter()->addText($preferences['pied'], ['size'=>8]); }
        if ($this->preferencesCabinet?->numeros($doc) ?? ($preferences['numerotation'] === null || in_array(explode(':',$doc->getCle())[0],(array) $preferences['numerotation'],true))) { $section->addFooter()->addPreserveText('{PAGE} / {NUMPAGES}', ['size'=>8]); }
        Html::addHtml($section, $this->versXhtml($doc->getContenu()), false, false);

        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        IOFactory::createWriter($phpWord, 'Word2007')->save($tmp);
        $contenu = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $contenu;
    }

    /** Archive ZIP : un dossier par groupe, chaque document en PDF et en DOCX. */
    public function zip(Mission $mission): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $slugger = new AsciiSlugger('fr');
        $preferences = $this->preferences();
        $n = 0;
        foreach ($mission->getDocuments() as $doc) {
            $base = sprintf('%02d-%s', ++$n, pathinfo($this->nomFichier($doc, 'pdf'), PATHINFO_FILENAME));
            $dossier = (string) $slugger->slug($doc->getGroupe());
            $zip->addFromString($dossier.'/'.$base.'.pdf', $this->pdf($doc));
            if ($preferences['word']) { $zip->addFromString($dossier.'/'.$base.'.docx', $this->docx($doc)); }
            if ($preferences['html']) { $zip->addFromString($dossier.'/'.$base.'.html', $this->html($doc)); }
        }
        $zip->close();

        $contenu = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $contenu;
    }

    public function nomFichier(Document $doc, string $extension): string
    {
        $slugger = new AsciiSlugger('fr');

        $modele = trim((string) $this->preferences()['nommage']);
        if ($modele !== '') {
            $m = $doc->getMission();
            $valeurs = ['date'=>date('ymd'), 'dossier'=>$m?->getDossier()?->getRaisonSociale() ?? 'Cabinet', 'id_mission'=>(string) ($m?->getId() ?? ''), 'livrable'=>$doc->getTitre(), 'type_mission'=>$m?->getModele()?->getCode() ?? '', 'version_livrable'=>(string) $doc->getVersion()];
            $nom = preg_replace_callback('/\{\{([a-z_]+)\}\}/', static fn($v)=>$valeurs[$v[1]] ?? '', $modele);
            return ($slugger->slug($nom)->truncate(180) ?: 'document').'.'.$extension;
        }
        return $slugger->slug($doc->getTitre())->truncate(100).'.'.$extension;
    }

    private function preferences(): array
    {
        return $this->preferencesCabinet?->lire() ?? ($this->em ? (new PreferencesCabinet($this->em))->lire() : PreferencesCabinet::DEFAUTS);
    }

    private function estPresence(Document $doc): bool
    {
        return str_contains($doc->getCle(), 'presence') || str_contains($doc->getCle(), 'attendance');
    }

    public function html(Document $document): string
    {
        $cabinet = $this->preferences();
        $annuel = ParcoursAnnuel::actif($document->getMission()?->getModele());
        $doc = clone $document;
        if ($this->estPresence($document) && $cabinet['presence_couverture']) {
            $titre = htmlspecialchars($document->getTitre(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $societe = htmlspecialchars($document->getMission()?->getDossier()?->getRaisonSociale() ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $doc->setContenu('<h1>'.$titre.'</h1><p>'.$societe.'</p><div style="page-break-after:always"></div>'.$document->getContenu());
        }
        $police = in_array($cabinet['police'], ['DejaVu Serif','DejaVu Sans'], true) ? $cabinet['police'] : 'DejaVu Serif';
        $couleur = preg_match('/^#[a-fA-F0-9]{6}$/', $cabinet['couleur']) ? $cabinet['couleur'] : '#19675d';
        $contraste = $cabinet['presentation'] === 'contraste';
        if ($contraste) { $couleur = '#111111'; }
        $taille = max(8, min(14, (float) $cabinet['taille']));
        if ($this->estPresence($document) && str_ends_with($cabinet['presence_format'], 'compact')) { $taille = max(8, $taille - 1); }
        $ligne = max(1, min(2, (float) $cabinet['interligne']));
        $style = "body {font-family:'$police'; font-size:{$taille}pt; line-height:$ligne;} .pdf-answer-table,table {font-size:".max(8,$taille-1)."pt;} h1,h2,.brand,.pdf-record-title {color:$couleur;} header {border-color:$couleur;} .rail {background:$couleur;}";
        if ($contraste) { $style .= 'body,p,footer,.series,.docket {color:#111;} th,.pdf-record-title {background:#eee;color:#111;} .docket,h2,td,th,.signature {border-color:#bbb;}'; }
        $html = $this->twig->render($cabinet['presentation'] === 'classique' ? 'pdf/document.html.twig' : 'pdf/atelier.html.twig', ['document'=>$doc,'cabinet'=>$cabinet,'annuel'=>$annuel]);
        return str_replace('</style>', $style.'</style>', $html);
    }

    /** PhpWord exige du XHTML bien formé (<br/> et non <br>) : on repasse par DOMDocument. */
    private function versXhtml(string $html): string
    {
        $html = str_replace(
            ['class="center"', 'class="signature"'],
            ['style="text-align:center"', 'style="text-align:right"'],
            $html,
        );

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $ancien = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($ancien);

        $sortie = '';
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body) {
            foreach ($body->childNodes as $noeud) {
                $sortie .= $dom->saveXML($noeud);
            }
        }

        return $sortie;
    }
}
