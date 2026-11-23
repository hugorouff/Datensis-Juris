<?php

namespace App\Service;

/** Garde les groupes de chiffres et leur unité ensemble, sans toucher aux attributs HTML. */
final class TypographieDocument
{
    public static function montantsInsecables(string $html): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $precedent = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
            $xpath = new \DOMXPath($dom);
            foreach ($xpath->query('//text()[not(ancestor::style) and not(ancestor::script)]') as $node) {
                $node->nodeValue = preg_replace_callback(
                    '/(?<![\pL\d.,])([+−-]?\d+(?:[ \x{00a0}\x{202f}]\d{3})*(?:[,.]\d{1,2})?)[ \x{00a0}\x{202f}]*(€|%)(?!\pL)/u',
                    static fn (array $m): string => str_replace([' ', "\u{202f}"], "\u{00a0}", $m[1])."\u{00a0}".$m[2],
                    $node->nodeValue,
                );
            }
            foreach ($xpath->query('//td') as $cellule) {
                if (preg_match('/^[+−-]?\d+(?:[ \x{00a0}\x{202f}]\d{3})*,\d{2}(?:[ \x{00a0}\x{202f}]*(?:€|%))?$/u', trim($cellule->textContent))) {
                    $cellule->setAttribute('class', trim($cellule->getAttribute('class').' pdf-numeric'));
                }
            }
            foreach (iterator_to_array($dom->childNodes) as $node) {
                if ($node->nodeType === XML_PI_NODE) { $dom->removeChild($node); }
            }
            return $dom->saveHTML() ?: $html;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($precedent);
        }
    }
}
