<?php

namespace App\Controller;

use App\Entity\Document;
use App\Service\DocumentExporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PreferencesApercuController extends AbstractController
{
    #[Route('/profil/apercu.pdf', name:'app_preferences_apercu', methods:['GET'])]
    #[IsGranted('ADMIN_JURIDIQUE')]
    public function __invoke(DocumentExporter $exporter): Response
    {
        $doc = (new Document())->setCle('apercu-preferences')->setTitre('Présentation des documents')->setContenu('<h1>Votre présentation documentaire</h1><h2>Exemple de mise en page</h2><p>Ce document illustre les réglages enregistrés : police, couleur, espacement, logo et mentions du cabinet.</p><table><tr><th>Poste</th><th>Montant</th></tr><tr><td>Résultat de l’exercice</td><td>3 338,10 €</td></tr><tr><td>Autres réserves</td><td>7 126,05 €</td></tr></table>');
        return new Response($exporter->pdf($doc), 200, ['Content-Type'=>'application/pdf','Cache-Control'=>'private, no-store']);
    }
}
