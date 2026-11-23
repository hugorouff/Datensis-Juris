<?php

namespace App\Enum;

enum MissionStatut: string
{
    case A_COMPLETER = 'a_completer';
    case EN_COURS = 'en_cours';
    case TERMINEE = 'terminee';
    case ANNULEE = 'annulee';

    public function label(): string
    {
        return match ($this) {
            self::A_COMPLETER => 'À compléter',
            self::EN_COURS => 'En cours',
            self::TERMINEE => 'Terminée',
            self::ANNULEE => 'Annulée',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::A_COMPLETER => 'badge-orange',
            self::EN_COURS => 'badge-blue',
            self::TERMINEE => 'badge-green',
            self::ANNULEE => 'badge-gray',
        };
    }

    public function estClos(): bool
    {
        return $this === self::TERMINEE || $this === self::ANNULEE;
    }
}
