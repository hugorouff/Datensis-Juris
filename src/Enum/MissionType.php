<?php

namespace App\Enum;

enum MissionType: string
{
    case ANNONCE_LEGALE = 'annonce_legale';
    case FORMALITE = 'formalite';
    case JURIDIQUE_ANNUEL = 'juridique_annuel';
    case SIGNATURE = 'signature';
    case SURVEILLANCE_CONTRAT = 'surveillance_contrat';
    case TELEDECLARATION = 'teledeclaration';
    case AUTRE = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::ANNONCE_LEGALE => 'Annonce légale',
            self::FORMALITE => 'Formalité',
            self::JURIDIQUE_ANNUEL => 'Juridique annuel',
            self::SIGNATURE => 'Signature électronique',
            self::SURVEILLANCE_CONTRAT => 'Surveillance de contrat',
            self::TELEDECLARATION => 'Télédéclaration',
            self::AUTRE => 'Autre',
        };
    }

    /** Segment d'URL utilisé par /tableau-de-bord/{slug} */
    public function slug(): string
    {
        return match ($this) {
            self::ANNONCE_LEGALE => 'annonces-legales',
            self::FORMALITE => 'formalites',
            self::JURIDIQUE_ANNUEL => 'juridique-annuel',
            self::SIGNATURE => 'signatures-electroniques',
            self::SURVEILLANCE_CONTRAT => 'surveillance-des-contrats',
            self::TELEDECLARATION => 'teledeclarations',
            self::AUTRE => 'autres',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->slug() === $slug) {
                return $case;
            }
        }

        return null;
    }
}
