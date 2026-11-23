<?php

namespace App\Form;

use App\Entity\MissionModele;
use App\Enum\MissionType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MissionModeleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, ['label' => 'Nom de la mission'])
            ->add('code', TextType::class, ['label' => 'Code (identifiant unique)'])
            ->add('categorie', EnumType::class, [
                'label' => 'Catégorie (menu Tableau de bord)',
                'class' => MissionType::class,
                'choice_label' => static fn (MissionType $t) => $t->label(),
            ])
            ->add('description', TextareaType::class, ['label' => 'Description', 'required' => false, 'attr' => ['rows' => 2]])
            ->add('questionnaire', TextareaType::class, [
                'label' => 'Questionnaire (JSON)',
                'attr' => ['rows' => 14, 'class' => 'mono'],
                'invalid_message' => 'JSON invalide : vérifiez les virgules et les guillemets.',
                'help' => 'Types : text, textarea, date, number, choice (+ "choices"), personne, personnes (+ "fiche"), lignes (+ "colonnes"). "section" regroupe les champs sous un titre.',
            ])
            ->add('documents', TextareaType::class, [
                'label' => 'Documents à produire (JSON)',
                'attr' => ['rows' => 10, 'class' => 'mono'],
                'invalid_message' => 'JSON invalide : vérifiez les virgules et les guillemets.',
                'help' => 'Chaque entrée : "modele" (code), "groupe", et éventuellement "par", "si_champ", "si_contient".',
            ])
            ->add('actif', CheckboxType::class, ['label' => 'Type de mission actif', 'required' => false])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer']);

        $builder->get('questionnaire')->addModelTransformer(JsonTransformer::create());
        $builder->get('documents')->addModelTransformer(JsonTransformer::create());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MissionModele::class]);
    }
}
