<?php

namespace App\Form;

use App\Service\PreferencesCabinet;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class PreferencesType extends AbstractType
{
    public function __construct(private readonly PreferencesCabinet $preferences) {}

    public function buildForm(FormBuilderInterface $b, array $options): void
    {
        $b->add('word', CheckboxType::class, ['label'=>'Inclure les fichiers Word (DOCX)', 'required'=>false])
            ->add('html', CheckboxType::class, ['label'=>'Inclure les fichiers HTML', 'required'=>false])
            ->add('presentation', ChoiceType::class, ['label'=>'Présentation', 'choices'=>['Atelier vert'=>'atelier','Classique'=>'classique','Contraste noir et blanc'=>'contraste']])
            ->add('police', ChoiceType::class, ['label'=>'Police de lecture', 'choices'=>['Avec empattements'=>'DejaVu Serif','Sans empattements'=>'DejaVu Sans']])
            ->add('taille', NumberType::class, ['label'=>'Taille du texte (points)', 'html5'=>true, 'constraints'=>[new Assert\Range(min:8,max:14)]])
            ->add('interligne', NumberType::class, ['label'=>'Interligne', 'html5'=>true, 'constraints'=>[new Assert\Range(min:1,max:2)]])
            ->add('couleur', ColorType::class, ['label'=>'Couleur des documents', 'constraints'=>[new Assert\Regex('/^#[0-9a-fA-F]{6}$/')]])
            ->add('logo_fichier', FileType::class, ['label'=>'Logo du cabinet (JPEG ou PNG)', 'mapped'=>false,'required'=>false,'constraints'=>[new Assert\Image(maxSize:'2M',mimeTypes:['image/jpeg','image/png'],maxWidth:800,maxHeight:800)]])
            ->add('supprimer_logo', CheckboxType::class, ['label'=>'Retirer le logo enregistré','mapped'=>false,'required'=>false])
            ->add('numerotation', ChoiceType::class, ['label'=>'Documents avec numéro de page', 'multiple'=>true,'expanded'=>true,'required'=>false,'choices'=>$this->preferences->modelesNumerotes()])
            ->add('presence_format', ChoiceType::class, ['label'=>'Format des feuilles de présence','choices'=>['Portrait compact'=>'portrait_compact','Portrait'=>'portrait','Paysage compact'=>'paysage_compact','Paysage'=>'paysage']])
            ->add('presence_couverture', CheckboxType::class, ['label'=>'Ajouter une page de garde aux feuilles de présence','required'=>false])
            ->add('entete', TextareaType::class, ['label'=>'En-tête des PDF','required'=>false])
            ->add('pied', TextareaType::class, ['label'=>'Pied de page des PDF','required'=>false]);
        foreach (['quitus_defaut'=>'Quitus à la gérance', 'confidentialite_defaut'=>'Confidentialité maximale des comptes', 'anonymisation_defaut'=>'Documents anonymisés', 'expert_defaut'=>'Êtes-vous l’expert-comptable ?', 'client_defaut'=>'Est-ce un client du cabinet ?', 'dossier_confidentiel_defaut'=>'Dossier confidentiel ?'] as $cle=>$label) {
            $b->add($cle, ChoiceType::class, ['label'=>$label,'required'=>false,'placeholder'=>false,'choices'=>['Ne pas préremplir'=>'','Non'=>'Non','Oui'=>'Oui']]);
        }
        $b->add('nommage', TextType::class, ['label'=>'Format du nom des fichiers', 'required'=>false, 'help'=>'Exemple : {{date}}-{{dossier}}-{{livrable}}. Variables : date, dossier, id_mission, livrable, type_mission, version_livrable. Extension automatique.',
            'constraints'=>[new Assert\Length(max:240),new Assert\Regex(pattern:'/^(?:\{\{(?:date|dossier|id_mission|livrable|type_mission|version_livrable)\}\}|[^{}\\\\\/\r\n])+$/u', match:true, message:'Utilisez uniquement les variables proposées, sans barre oblique ni retour à la ligne.')]])
            ->add('save', SubmitType::class, ['label'=>'Enregistrer les préférences']);
    }
}
