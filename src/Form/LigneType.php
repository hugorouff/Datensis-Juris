<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Une ligne d'un champ « lignes » : ses colonnes viennent de la description JSON du questionnaire. */
class LigneType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach ($options['colonnes'] as $colonne) {
            ChampsFormulaire::ajouter($builder, $colonne, false, $options['dossier']);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['colonnes' => [], 'label' => false, 'dossier' => null]);
        $resolver->setAllowedTypes('colonnes', 'array');
    }
}
