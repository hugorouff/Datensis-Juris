<?php

namespace App\Enum;

/** Les trois onglets de suivi d'une mission : signatures, formalités, archivage. */
enum SuiviType: string
{
    case SIGNATURE = 'signature';
    case FORMALITE = 'formalite';
    case ARCHIVE = 'archive';

    public function label(): string
    {
        return match ($this) {
            self::SIGNATURE => 'Signature',
            self::FORMALITE => 'Formalité',
            self::ARCHIVE => 'Document archivé',
        };
    }

    /** Segment d'URL de l'onglet correspondant. */
    public function onglet(): string
    {
        return match ($this) {
            self::SIGNATURE => 'signatures',
            self::FORMALITE => 'formalites',
            self::ARCHIVE => 'archivage',
        };
    }

    public static function fromOnglet(string $onglet): ?self
    {
        foreach (self::cases() as $c) {
            if ($c->onglet() === $onglet) {
                return $c;
            }
        }

        return null;
    }

    /** @return array<string, string> valeur => libellé */
    public function statuts(): array
    {
        return match ($this) {
            self::SIGNATURE => ['a_envoyer' => 'À envoyer', 'envoyee' => 'Envoyée', 'signee' => 'Signée', 'refusee' => 'Refusée'],
            self::FORMALITE => ['a_faire' => 'À faire', 'deposee' => 'Déposée', 'validee' => 'Validée', 'rejetee' => 'Rejetée'],
            self::ARCHIVE => ['archive' => 'Archivé'],
        };
    }

    public function aide(): string
    {
        return match ($this) {
            self::SIGNATURE => 'Suivez ici chaque demande de signature. L’envoi en ligne via un prestataire de signature électronique pourra être branché plus tard : en attendant, changez le statut à la main.',
            self::FORMALITE => 'Listez les formalités à accomplir (dépôt au greffe, publication, déclarations…) et suivez leur avancement.',
            self::ARCHIVE => 'Conservez ici les pièces signées et justificatifs de la mission (PDF, scans…).',
        };
    }
}
