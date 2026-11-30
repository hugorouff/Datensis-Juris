<?php

namespace App\Service;

use App\Entity\Acte;
use App\Entity\ActeModele;
use App\Entity\Dossier;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;

/**
 * Transforme un modèle d'acte + un dossier + des données saisies en PDF.
 *
 * Le texte du modèle est stocké en base et édité par des humains : il est donc
 * exécuté dans un bac à sable Twig (tags, filtres et fonctions en liste blanche)
 * pour qu'un modèle ne puisse jamais exécuter de code.
 */
final class ActeGenerator
{
    public function __construct(
        private readonly Environment $twig,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly ?PreferencesCabinet $preferencesCabinet = null,
    ) {
    }

    /** Génère le PDF, l'écrit dans var/actes/ et retourne le nom du fichier. */
    public function generer(Acte $acte): string
    {
        $modele = $acte->getModele();
        $dossier = $acte->getDossier();
        if (!$modele || !$dossier) {
            throw new \LogicException('Acte incomplet : modèle ou dossier manquant.');
        }

        $corps = $this->rendreCorps($modele, $dossier, $acte->getDonnees());
        $html = $this->twig->render('pdf/acte.html.twig', ['acte' => $acte, 'corps' => $corps, 'cabinet' => $this->preferencesCabinet?->lire() ?? PreferencesCabinet::DEFAUTS]);

        $dir = $this->dossierStockage();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Impossible de créer %s', $dir));
        }

        $fichier = sprintf('acte-%s.pdf', bin2hex(random_bytes(8)));
        file_put_contents($dir.'/'.$fichier, $this->htmlVersPdf($html));

        return $fichier;
    }

    public function cheminPdf(Acte $acte): ?string
    {
        if (!$acte->getFichier()) {
            return null;
        }
        $chemin = $this->dossierStockage().'/'.basename($acte->getFichier());

        return is_file($chemin) ? $chemin : null;
    }

    /**
     * Rend le texte du modèle (HTML) avec les variables du dossier et de la saisie.
     *
     * @param array<string, mixed> $donnees
     */
    public function rendreCorps(ActeModele $modele, Dossier $dossier, array $donnees): string
    {
        return $this->bacASable($modele->getContenu())->render('acte', [
            'dossier' => $this->variablesDossier($dossier),
            'd' => $donnees,
            'today' => (new \DateTimeImmutable())->format('d/m/Y'),
        ]);
    }

    /** Vérifie qu'un contenu de modèle compile. Retourne le message d'erreur, ou null si OK. */
    public function valider(string $contenu): ?string
    {
        try {
            $this->bacASable($contenu)->load('acte');
        } catch (TwigError $e) {
            return $e->getRawMessage();
        }

        return null;
    }

    private function bacASable(string $source): Environment
    {
        $policy = new SecurityPolicy(
            ['if', 'for', 'set'],
            ['escape', 'e', 'date', 'number_format', 'upper', 'lower', 'capitalize', 'title', 'default', 'nl2br', 'abs', 'length', 'join'],
            [],  // méthodes d'objets : aucune
            [],  // propriétés d'objets : aucune
            [],  // fonctions : aucune
        );

        $env = new Environment(new ArrayLoader(['acte' => $source]), [
            'autoescape' => 'html',
            'strict_variables' => false,
        ]);
        $env->addExtension(new SandboxExtension($policy, true));

        return $env;
    }

    /** @return array<string, mixed> */
    private function variablesDossier(Dossier $d): array
    {
        return [
            'raison_sociale' => $d->getRaisonSociale(),
            'forme_juridique' => $d->getFormeJuridique(),
            'siren' => $d->getSirenFormate(),
            'capital' => (float) ($d->getCapital() ?? 0),
            'adresse' => $d->getAdresse(),
            'code_postal' => $d->getCodePostal(),
            'ville' => $d->getVille(),
            'greffe' => $d->getGreffe(),
            'representant_legal' => $d->getRepresentantLegal(),
            'date_cloture' => $d->getDateCloture()?->format('d/m'),
        ];
    }

    private function htmlVersPdf(string $html): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Serif');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->setChroot($this->projectDir);

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        // Numérotation des pages
        $canvas = $dompdf->getCanvas();
        $police = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text(500, 810, 'Page {PAGE_NUM} / {PAGE_COUNT}', $police, 8, [0.4, 0.4, 0.4]);

        return $dompdf->output();
    }

    private function dossierStockage(): string
    {
        return $this->projectDir.'/var/actes';
    }
}
