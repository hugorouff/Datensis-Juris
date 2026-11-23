<?php

namespace App\Enum;

/**
 * Les "fiches" de la Base de données. Chaque type décrit ses champs dans schema() :
 * ajouter un champ ici le fait apparaître dans le formulaire, sans migration.
 */
enum FicheType: string
{
    case PERSONNE_PHYSIQUE = 'personne_physique';
    case PERSONNE_MORALE = 'personne_morale';
    case ORGANISME = 'organisme';
    case BANQUE = 'banque';

    private const REGIMES = [
        'Célibataire',
        'Marié(e) sous le régime de la communauté légale',
        'Marié(e) sous le régime de la communauté universelle',
        'Marié(e) sous le régime de la séparation de biens',
        'Marié(e) sous le régime de la participation aux acquêts',
        'Pacsé(e)',
        'Divorcé(e)',
        'Veuf(ve)',
    ];

    public function label(): string
    {
        return match ($this) {
            self::PERSONNE_PHYSIQUE => 'Personne physique',
            self::PERSONNE_MORALE => 'Personne morale',
            self::ORGANISME => 'Organisme',
            self::BANQUE => 'Banque',
        };
    }

    public function pluriel(): string
    {
        return match ($this) {
            self::PERSONNE_PHYSIQUE => 'Personnes physiques',
            self::PERSONNE_MORALE => 'Personnes morales',
            self::ORGANISME => 'Organismes',
            self::BANQUE => 'Banques',
        };
    }

    public function slug(): string
    {
        return match ($this) {
            self::PERSONNE_PHYSIQUE => 'personnes-physiques',
            self::PERSONNE_MORALE => 'personnes-morales',
            self::ORGANISME => 'organismes',
            self::BANQUE => 'banques',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $c) {
            if ($c->slug() === $slug) {
                return $c;
            }
        }

        return null;
    }

    /** Colonnes (hors libellé) affichées dans la liste. @return list<string> */
    public function colonnes(): array
    {
        return match ($this) {
            self::PERSONNE_PHYSIQUE => ['email', 'ville'],
            self::PERSONNE_MORALE => ['siren', 'ville'],
            self::ORGANISME => ['type', 'ville'],
            self::BANQUE => ['bic', 'ville'],
        };
    }

    /** @param array<string, mixed> $d */
    public function libelleFrom(array $d): string
    {
        $v = static fn (string $k): string => trim((string) ($d[$k] ?? ''));

        return match ($this) {
            self::PERSONNE_PHYSIQUE => trim($v('prenom').' '.mb_strtoupper($v('nom'))),
            self::PERSONNE_MORALE => $v('raison_sociale'),
            self::ORGANISME, self::BANQUE => $v('nom'),
        } ?: '(sans nom)';
    }

    /** @return list<array<string, mixed>> */
    public function schema(): array
    {
        $adresse = [
            ['name' => 'adresse', 'label' => 'Adresse', 'type' => 'text'],
            ['name' => 'code_postal', 'label' => 'Code postal', 'type' => 'text'],
            ['name' => 'ville', 'label' => 'Ville', 'type' => 'text'],
        ];

        return match ($this) {
            self::PERSONNE_PHYSIQUE => [
                ['name' => 'civilite', 'label' => 'Civilité', 'type' => 'choice', 'choices' => ['M.', 'Mme'], 'required' => true],
                ['name' => 'nom', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                ['name' => 'prenom', 'label' => 'Prénom', 'type' => 'text', 'required' => true],
                ['name' => 'date_naissance', 'label' => 'Date de naissance', 'type' => 'date'],
                ['name' => 'lieu_naissance', 'label' => 'Lieu de naissance', 'type' => 'text'],
                ['name' => 'nationalite', 'label' => 'Nationalité', 'type' => 'text'],
                ['name' => 'profession', 'label' => 'Profession', 'type' => 'text'],
                ...$adresse,
                ['name' => 'email', 'label' => 'Adresse mail', 'type' => 'text'],
                ['name' => 'regime_matrimonial', 'label' => 'Situation matrimoniale', 'type' => 'choice', 'choices' => self::REGIMES],
                ['name' => 'pere', 'label' => 'Nom complet du père (filiation)', 'type' => 'text'],
                ['name' => 'mere', 'label' => 'Nom complet et nom de naissance de la mère (filiation)', 'type' => 'text'],
                ['name' => 'conjoint', 'label' => 'Nom et prénom du conjoint', 'type' => 'text'],
            ],
            self::PERSONNE_MORALE => [
                ['name' => 'raison_sociale', 'label' => 'Raison sociale', 'type' => 'text', 'required' => true],
                ['name' => 'forme_juridique', 'label' => 'Forme juridique', 'type' => 'text'],
                ['name' => 'siren', 'label' => 'SIREN', 'type' => 'text'],
                ['name' => 'capital', 'label' => 'Capital (€)', 'type' => 'number'],
                ['name' => 'rcs_ville', 'label' => 'Greffe d’immatriculation (RCS de …)', 'type' => 'text'],
                ...$adresse,
                ['name' => 'representant', 'label' => 'Représentant légal', 'type' => 'text'],
            ],
            self::ORGANISME => [
                ['name' => 'nom', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                ['name' => 'type', 'label' => 'Type', 'type' => 'choice', 'choices' => ['Greffe du tribunal de commerce', 'INPI', 'Service des impôts des entreprises', 'URSSAF', 'Journal d’annonces légales', 'Autre']],
                ...$adresse,
                ['name' => 'email', 'label' => 'Adresse mail', 'type' => 'text'],
                ['name' => 'telephone', 'label' => 'Téléphone', 'type' => 'text'],
            ],
            self::BANQUE => [
                ['name' => 'nom', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                ...$adresse,
                ['name' => 'bic', 'label' => 'BIC', 'type' => 'text'],
                ['name' => 'email', 'label' => 'Adresse mail du contact', 'type' => 'text'],
                ['name' => 'telephone', 'label' => 'Téléphone', 'type' => 'text'],
            ],
        };
    }
}
