<?php

namespace App\Enum;

enum ActeStatut: string
{
    case BROUILLON = 'brouillon';
    case VALIDE = 'valide';
    case SIGNE = 'signe';

    public function label(): string
    {
        return match ($this) {
            self::BROUILLON => 'Brouillon',
            self::VALIDE => 'Validé',
            self::SIGNE => 'Signé',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::BROUILLON => 'badge-gray',
            self::VALIDE => 'badge-blue',
            self::SIGNE => 'badge-green',
        };
    }
}
