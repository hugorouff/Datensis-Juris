<?php
namespace App\Controller;
use App\Entity\EntreeCabinet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
#[IsGranted('ROLE_ADMIN')]
final class NotificationInscriptionController extends AbstractController
{
    #[Route('/administration/notifications',name:'app_notifications_inscription',methods:['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        return $this->render('page/notifications.html.twig',['notifications'=>$em->getRepository(EntreeCabinet::class)->findBy(['rubrique'=>'notification-inscription'],['id'=>'DESC'],200)]);
    }
    #[Route('/administration/notifications/{id}/lire',name:'app_notification_lire',requirements:['id'=>'\d+'],methods:['POST'])]
    public function lire(EntreeCabinet $entree, Request $request, EntityManagerInterface $em): Response
    {
        if ($entree->getRubrique() !== 'notification-inscription') { throw $this->createNotFoundException(); }
        if (!$this->isCsrfTokenValid('notification-'.$entree->getId(),(string)$request->request->get('_token'))) { throw $this->createAccessDeniedException(); }
        $entree->setDonnees(array_replace($entree->getDonnees(),['lu'=>true])); $em->flush();
        return $this->redirectToRoute('app_notifications_inscription',[],303);
    }
}
