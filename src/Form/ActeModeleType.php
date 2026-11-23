<?php

namespace App\Form;

use App\Entity\ActeModele;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ActeModeleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, ['label' => 'Titre du modèle'])
            ->add('code', TextType::class, ['label' => 'Code (identifiant unique)', 'help' => 'Ex. pv-ago-comptes'])
            ->add('description', TextareaType::class, ['label' => 'Description', 'required' => false, 'attr' => ['rows' => 2]])
            ->add('champs', TextareaType::class, [
                'label' => 'Champs à saisir (JSON)',
                'attr' => ['rows' => 12, 'class' => 'mono'],
                'invalid_message' => 'JSON invalide : vérifiez les virgules et les guillemets.',
                'help' => 'Types : text, textarea, date, number, choice (avec "choices": [...]).',
            ])
            ->add('contenu', TextareaType::class, [
                'label' => 'Texte de l’acte (HTML + Twig)',
                'attr' => ['rows' => 24, 'class' => 'mono'],
                'help' => 'Variables : {{ dossier.raison_sociale }}, {{ d.nom_du_champ }}, {{ today }}.',
            ])
            ->add('actif', CheckboxType::class, ['label' => 'Modèle actif', 'required' => false])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer le modèle']);

        $builder->get('champs')->addModelTransformer(new CallbackTransformer(
            static fn (?array $champs) => json_encode($champs ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            static function (?string $json): array {
                $data = json_decode((string) $json, true);
                if (!is_array($data)) {
                    throw new TransformationFailedException('JSON invalide');
                }

                return array_values($data);
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ActeModele::class]);
    }
}
