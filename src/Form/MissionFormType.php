<?php

namespace App\Form;

use App\Entity\Mission;
use App\Enum\MissionStatut;
use App\Enum\MissionType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MissionFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, ['label' => 'Type de mission', 'class' => MissionType::class, 'choice_label' => static fn (MissionType $t) => $t->label()])
            ->add('titre', TextType::class, ['label' => 'Titre'])
            ->add('statut', EnumType::class, ['label' => 'Statut', 'class' => MissionStatut::class, 'choice_label' => static fn (MissionStatut $s) => $s->label()])
            ->add('echeance', DateType::class, ['label' => 'Échéance', 'required' => false, 'widget' => 'single_text', 'input' => 'datetime_immutable'])
            ->add('notes', TextareaType::class, ['label' => 'Notes', 'required' => false, 'attr' => ['rows' => 4]])
            ->add('save', SubmitType::class, ['label' => 'Créer la mission']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Mission::class]);
    }
}
