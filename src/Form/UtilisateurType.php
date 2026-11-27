<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class UtilisateurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $contraintes = [new Length(min: 8, minMessage: 'Au moins 8 caractères.')];
        if ($options['nouveau']) {
            $contraintes[] = new NotBlank(message: 'Choisissez un mot de passe.');
        }

        $builder
            ->add('nom', TextType::class, ['label' => 'Nom affiché', 'constraints' => [new NotBlank()]])
            ->add('email', EmailType::class, ['label' => 'Adresse mail', 'constraints' => [new NotBlank()]])
            ->add('roles', ChoiceType::class, [
                'label' => 'Droits',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'property_path' => 'assignedRoles',
                'choices' => ['En attente de validation (aucun accès)' => 'ROLE_PENDING', 'Administrateur global (toutes les sociétés et utilisateurs)' => 'ROLE_ADMIN'],
                'help' => 'Décochez « En attente de validation » pour autoriser le collaborateur. Ne cochez Administrateur que si nécessaire.',
            ])
            ->add('plainPassword', PasswordType::class, [
                'label' => $options['nouveau'] ? 'Mot de passe' : 'Nouveau mot de passe (laisser vide pour ne pas changer)',
                'mapped' => false,
                'required' => $options['nouveau'],
                'constraints' => $contraintes,
                'attr' => ['autocomplete' => 'new-password'],
            ])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => User::class, 'nouveau' => false]);
    }
}
