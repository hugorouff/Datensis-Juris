<?php

namespace App\Form;

use App\Entity\Fiche;
use App\Entity\Dossier;
use App\Enum\FicheType;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Construit des champs de formulaire à partir d'une description JSON/PHP.
 * Utilisé par les questionnaires de mission et par les fiches de la Base de données.
 *
 * Types : text, textarea, date, number, choice, personne, personnes
 */
final class ChampsFormulaire
{
    public const TYPES = ['text', 'textarea', 'date', 'number', 'choice', 'personne', 'personnes', 'lignes'];

    /** @param array<string, mixed> $champ */
    public static function ajouter(FormBuilderInterface $builder, array $champ, bool $requisParDefaut, ?Dossier $dossier = null): void
    {
        $nom = (string) ($champ['name'] ?? throw new \InvalidArgumentException('Champ sans "name".'));
        $options = ['label' => $champ['label'] ?? $nom, 'required' => (bool) ($champ['required'] ?? $requisParDefaut)];
        if (!empty($champ['aide'])) {
            $options['help'] = $champ['aide'];
        }

        switch ($champ['type'] ?? 'text') {
            case 'textarea':
                $builder->add($nom, TextareaType::class, $options + ['attr' => ['rows' => 4]]);
                break;
            case 'date':
                $builder->add($nom, DateType::class, $options + ['widget' => 'single_text', 'input' => 'string']);
                break;
            case 'number':
                $builder->add($nom, NumberType::class, $options + ['scale' => 2, 'html5' => true]);
                break;
            case 'choice':
                $choix = array_values(array_map('strval', (array) ($champ['choices'] ?? [])));
                $builder->add($nom, ChoiceType::class, $options + ['choices' => array_combine($choix, $choix), 'placeholder' => '— Choisir —', 'expanded' => (bool) ($champ['expanded'] ?? false)]);
                break;
            case 'lignes':
                // Tableau : "colonnes" décrit chaque colonne comme un champ ordinaire (text, number, choice…)
                $builder->add($nom, CollectionType::class, [
                    'label' => $champ['label'] ?? $nom,
                    'required' => false,
                    'entry_type' => LigneType::class,
                    'entry_options' => ['colonnes' => (array) ($champ['colonnes'] ?? []), 'label' => false, 'dossier' => $dossier],
                    'allow_add' => true,
                    'allow_delete' => true,
                    'delete_empty' => static fn ($ligne) => !is_array($ligne) || count(array_filter($ligne, static fn ($v) => $v !== null && $v !== '')) === 0,
                    'help' => $champ['aide'] ?? 'Utilisez « Ajouter une ligne » pour chaque élément.',
                ]);
                break;
            case 'personne':
            case 'personnes':
                $multiple = $champ['type'] === 'personnes';
                $type = FicheType::tryFrom((string) ($champ['fiche'] ?? '')) ?? FicheType::PERSONNE_PHYSIQUE;
                $builder->add($nom, EntityType::class, $options + [
                    'class' => Fiche::class,
                    'multiple' => $multiple,
                    'expanded' => $multiple,
                    'placeholder' => '— Choisir —',
                    'choice_label' => 'libelle',
                    'query_builder' => static function (EntityRepository $r) use ($type, $dossier) {
                        $qb = $r->createQueryBuilder('f')->andWhere('f.type = :t')->setParameter('t', $type)->orderBy('f.libelle', 'ASC');
                        if ($dossier) { $qb->andWhere('f.dossier = :dossier')->setParameter('dossier', $dossier); }
                        else { $qb->andWhere('f.dossier IS NULL'); }
                        return $qb;
                    },
                    'help' => $champ['aide'] ?? 'À créer dans le dossier permanent de la société : '.$type->pluriel().'.',
                ]);
                break;
            default:
                $builder->add($nom, TextType::class, $options);
        }
    }

    /**
     * Réponses stockées (ids de fiches) -> données du formulaire (entités).
     *
     * @param list<array<string, mixed>> $champs
     * @param array<string, mixed>       $stocke
     *
     * @return array<string, mixed>
     */
    public static function versFormulaire(EntityManagerInterface $em, array $champs, array $stocke, ?Dossier $dossier = null): array
    {
        $data = [];
        foreach ($champs as $champ) {
            $nom = (string) ($champ['name'] ?? '');
            if ($nom === '') {
                continue;
            }
            $val = array_key_exists($nom, $stocke) ? $stocke[$nom] : ($champ['defaut'] ?? null);
            $data[$nom] = match ($champ['type'] ?? 'text') {
                'personnes' => $val ? array_values($em->getRepository(Fiche::class)->findBy(['id' => (array) $val, 'dossier' => $dossier])) : [],
                'personne' => $val ? $em->getRepository(Fiche::class)->findOneBy(['id' => $val, 'dossier' => $dossier]) : null,
                'lignes' => is_array($val) ? array_values($val) : [],
                default => $val,
            };
        }

        return $data;
    }

    /**
     * Données du formulaire (entités) -> réponses stockables en JSON.
     *
     * @param list<array<string, mixed>> $champs
     * @param array<string, mixed>       $data
     *
     * @return array<string, mixed>
     */
    public static function versStockage(array $champs, array $data): array
    {
        $reponses = [];
        foreach ($champs as $champ) {
            $nom = (string) ($champ['name'] ?? '');
            if ($nom === '') {
                continue;
            }
            $val = $data[$nom] ?? null;
            $reponses[$nom] = match ($champ['type'] ?? 'text') {
                'personnes' => array_map(static fn (Fiche $f) => $f->getId(), $val instanceof Collection ? $val->toArray() : (array) $val),
                'personne' => $val instanceof Fiche ? $val->getId() : null,
                'lignes' => array_values(array_filter(
                    (array) $val,
                    static fn ($l) => is_array($l) && array_filter($l, static fn ($v) => $v !== null && $v !== '') !== [],
                )),
                default => $val,
            };
        }

        return $reponses;
    }
}
