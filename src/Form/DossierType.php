<?php

namespace App\Form;

use App\Entity\Dossier;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DossierType extends AbstractType
{
    private const FORMES = ['SAS', 'SASU', 'SARL', 'EURL', 'SA', 'SCI', 'SNC', 'SCP', 'SELARL', 'Association', 'Entreprise individuelle', 'Autre'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('raisonSociale', TextType::class, ['label' => 'Raison sociale'])
            ->add('formeJuridique', ChoiceType::class, [
                'label' => 'Forme juridique',
                'required' => false,
                'placeholder' => '— Choisir —',
                'choices' => array_combine(self::FORMES, self::FORMES),
            ])
            ->add('siren', TextType::class, ['label' => 'SIREN', 'required' => false, 'attr' => ['inputmode' => 'numeric', 'placeholder' => '9 chiffres']])
            ->add('capital', NumberType::class, ['label' => 'Capital social (€)', 'required' => false, 'input' => 'string', 'scale' => 2])
            ->add('adresse', TextType::class, ['label' => 'Adresse du siège', 'required' => false])
            ->add('codePostal', TextType::class, ['label' => 'Code postal', 'required' => false])
            ->add('ville', TextType::class, ['label' => 'Ville', 'required' => false])
            ->add('greffe', TextType::class, ['label' => 'Greffe d’immatriculation (RCS de …)', 'required' => false, 'attr' => ['placeholder' => 'ex. Bourges']])
            ->add('representantLegal', TextType::class, ['label' => 'Représentant légal', 'required' => false])
            ->add('dateCloture', DateType::class, [
                'label' => 'Date de clôture de l’exercice',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'help' => 'Seuls le jour et le mois comptent (ex. 31/12).',
            ])
            ->add('collaborateurs', EntityType::class, [
                'label' => 'Collaborateurs',
                'class' => User::class,
                'choice_label' => 'nom',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('expertComptable', ChoiceType::class, ['label'=>'Êtes-vous l’expert-comptable ?', 'required'=>false, 'placeholder'=>'À préciser', 'choices'=>['Oui'=>true,'Non'=>false]])
            ->add('clientCabinet', ChoiceType::class, ['label'=>'Client du cabinet ?', 'required'=>false, 'placeholder'=>'À préciser', 'choices'=>['Oui'=>true,'Non'=>false]])
            ->add('confidentiel', ChoiceType::class, ['label'=>'Dossier confidentiel ?', 'required'=>false, 'placeholder'=>'À préciser', 'choices'=>['Oui'=>true,'Non'=>false], 'help'=>'Indicateur interne : tous les dossiers sont réservés aux collaborateurs affectés et aux administrateurs.'])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer']);

        if (!$options['gerer_acces']) {
            $builder->remove('collaborateurs');
            $builder->remove('confidentiel');
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Dossier::class, 'gerer_acces' => false]);
    }
}
