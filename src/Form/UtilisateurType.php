<?php
namespace App\Form;
use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
final class UtilisateurType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = ['Collaborateur'=>'ROLE_USER', 'Chef de cabinet'=>'ROLE_CHEF_CABINET'];
        if (!$options['soi_meme']) { $choices['Administrateur'] = 'ROLE_ADMIN'; }
        $builder->add('roles', ChoiceType::class, [
            'label'=>'Rôle(s)', 'mapped'=>false, 'multiple'=>$options['soi_meme'], 'expanded'=>true,
            'required'=>!$options['soi_meme'], 'choices'=>$choices, 'data'=>$options['roles_initiaux'],
            'constraints'=>$options['soi_meme'] ? [] : [new NotBlank()],
        ])->add('save', SubmitType::class, ['label'=>'Enregistrer les rôles']);
    }
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['soi_meme'=>false, 'roles_initiaux'=>null]);
    }
}
