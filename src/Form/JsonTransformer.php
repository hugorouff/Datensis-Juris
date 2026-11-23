<?php

namespace App\Form;

use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;

final class JsonTransformer
{
    /** Affiche un tableau en JSON lisible dans un textarea, et relit ce JSON à l'enregistrement. */
    public static function create(): CallbackTransformer
    {
        return new CallbackTransformer(
            static fn (?array $v) => json_encode($v ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            static function (?string $json): array {
                $data = json_decode(trim((string) $json) === '' ? '[]' : (string) $json, true);
                if (!is_array($data)) {
                    throw new TransformationFailedException('JSON invalide');
                }

                return array_values($data);
            },
        );
    }
}
