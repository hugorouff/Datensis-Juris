<?php

namespace App\EventSubscriber;

use App\Entity\User;
use App\Entity\Dossier;
use App\Entity\Fiche;
use App\Entity\Mission;
use App\Entity\Document;
use App\Entity\Suivi;
use App\Entity\Acte;
use App\Entity\Evenement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final class ConfidentialiteSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Security $security) {}
    public static function getSubscribedEvents(): array { return [KernelEvents::CONTROLLER=>'configurer', KernelEvents::CONTROLLER_ARGUMENTS=>'verifier']; }
    public function configurer(ControllerEvent $event): void
    {
        $filtres = $this->em->getFilters();
        if ($filtres->isEnabled('dossiers_confidentiels')) { $filtres->disable('dossiers_confidentiels'); }
        $user = $this->security->getUser();
        if ($user instanceof User && !$this->security->isGranted('ADMIN_JURIDIQUE')) {
            $filtres->enable('dossiers_confidentiels')->setParameter('utilisateur', $user->getId());
        }
    }

    public function verifier(ControllerArgumentsEvent $event): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || $this->security->isGranted('ADMIN_JURIDIQUE')) { return; }
        foreach ($event->getArguments() as $objet) {
            $dossier = match (true) {
                $objet instanceof Dossier => $objet,
                $objet instanceof Mission, $objet instanceof Acte, $objet instanceof Fiche => $objet->getDossier(),
                $objet instanceof Document, $objet instanceof Suivi, $objet instanceof Evenement => $objet->getMission()?->getDossier(),
                default => null,
            };
            if (!$dossier) {
                if ($objet instanceof Fiche || $objet instanceof Mission || $objet instanceof Acte || $objet instanceof Document || $objet instanceof Suivi || $objet instanceof Evenement) {
                    throw new NotFoundHttpException('Dossier introuvable.');
                }
                continue;
            }
            foreach ($dossier->getCollaborateurs() as $collaborateur) {
                if ($collaborateur->getId() === $user->getId()) { continue 2; }
            }
            throw new NotFoundHttpException('Dossier introuvable.');
        }
    }
}
