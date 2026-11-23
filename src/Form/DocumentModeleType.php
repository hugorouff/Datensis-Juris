<?php

namespace App\Form;

use App\Entity\DocumentModele;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DocumentModeleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, ['label' => 'Titre du document', 'help' => 'Peut contenir des variables : Déclaration de {{ personne.nom_complet }}'])
            ->add('code', TextType::class, ['label' => 'Code (identifiant unique)', 'help' => 'Ex. statuts-sas'])
            ->add('description', TextType::class, ['label' => 'Description courte', 'required' => false])
            ->add('contenu', TextareaType::class, ['label' => 'Texte du document (HTML + Twig)', 'attr' => ['rows' => 26, 'class' => 'mono']])
            ->add('actif', CheckboxType::class, ['label' => 'Modèle actif', 'required' => false])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DocumentModele::class]);
    }
}
