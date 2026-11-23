<?php

namespace App\Form;

use App\Entity\Clause;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ClauseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, ['label' => 'Titre'])
            ->add('code', TextType::class, ['label' => 'Code', 'help' => 'Utilisé dans les modèles : {{ clauses.mon_code }} (minuscules, chiffres, underscores).'])
            ->add('categorie', TextType::class, ['label' => 'Catégorie', 'required' => false])
            ->add('contenu', TextareaType::class, ['label' => 'Texte de la clause (HTML + variables)', 'attr' => ['rows' => 12, 'class' => 'mono']])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer la clause']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Clause::class]);
    }
}
