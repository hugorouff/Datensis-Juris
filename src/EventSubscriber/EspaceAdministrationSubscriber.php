<?php
namespace App\EventSubscriber;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
final class EspaceAdministrationSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Security $security, private readonly UrlGeneratorInterface $urls) {}
    public static function getSubscribedEvents(): array { return [KernelEvents::REQUEST => ['verifier', 0]]; }
    public function verifier(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) { return; }
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->hasLegalAccess()) { return; }
        $route = $event->getRequest()->attributes->get('_route');
        if (in_array($route, ['app_profil','app_utilisateur_index','app_utilisateur_new','app_utilisateur_edit','app_notifications_inscription','app_notification_lire','app_logout','app_login','app_register'], true)) { return; }
        if ($route === 'app_dashboard') { $event->setResponse(new RedirectResponse($this->urls->generate('app_profil'))); return; }
        throw new AccessDeniedHttpException('Ajoutez un rôle juridique à votre compte pour accéder à cet espace.');
    }
}
