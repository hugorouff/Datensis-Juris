<?php
namespace App\Controller;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{EmailType, TextType, PasswordType, RepeatedType, ChoiceType};
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        if ($this->getUser()) { return $this->redirectToRoute('app_dashboard'); }
        $form = $this->createFormBuilder(null, ['csrf_token_id'=>'registration'])
            ->add('nom', TextType::class, ['label'=>'Nom et prénom','constraints'=>[new Assert\NotBlank(),new Assert\Length(max:120)],'attr'=>['autocomplete'=>'name']])
            ->add('email', EmailType::class, ['label'=>'Adresse mail','constraints'=>[new Assert\NotBlank(),new Assert\Email(),new Assert\Length(max:180)],'attr'=>['autocomplete'=>'email']])
            ->add('password', RepeatedType::class, ['type'=>PasswordType::class,'first_options'=>['label'=>'Mot de passe'],'second_options'=>['label'=>'Confirmer le mot de passe'],'options'=>['attr'=>['autocomplete'=>'new-password']],'invalid_message'=>'Les mots de passe doivent être identiques.','constraints'=>[new Assert\NotBlank(),new Assert\Length(min:12,max:128)]])
            ->add('fonction', ChoiceType::class, ['label'=>'Fonction souhaitée','choices'=>['Collaborateur'=>'ROLE_USER','Chef de cabinet'=>'ROLE_CHEF_CABINET'],'data'=>'ROLE_USER'])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $email = mb_strtolower(trim($data['email']));
            $existing = $em->getRepository(User::class)->createQueryBuilder('u')->andWhere('LOWER(u.email) = :email')->setParameter('email',$email)->setMaxResults(1)->getQuery()->getOneOrNullResult();
            if (!$existing) {
                $user = (new User())->setNom(trim($data['nom']))->setEmail($email)->setRoles(['ROLE_USER']);
                $user->setPassword($hasher->hashPassword($user, $data['password']));
                $em->persist($user);
                $em->persist((new \App\Entity\EntreeCabinet())->setRubrique('notification-inscription')->setTitre('Nouvelle inscription')->setDonnees(['nom'=>$user->getNom(), 'email'=>$user->getEmail(), 'lu'=>false, 'fonction'=>$data['fonction']]));
                try { $em->flush(); } catch (UniqueConstraintViolationException) { /* same response for concurrent duplicates */ }
            }
            $this->addFlash('success', 'Si votre adresse est disponible, votre compte est créé. Connectez-vous ; un administrateur vous attribuera les sociétés sur lesquelles vous pouvez travailler.');
            return $this->redirectToRoute('app_login', [], 303);
        }
        return $this->render('security/register.html.twig', ['form'=>$form->createView()], new Response(status: $form->isSubmitted()?422:200));
    }
}
