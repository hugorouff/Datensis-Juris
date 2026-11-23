<?php

namespace App\Service;

/**
 * Contrôles de base d'un Fichier des Écritures Comptables (FEC) :
 * structure (18 colonnes), dates, montants, équilibre de chaque écriture et du fichier.
 * Ce n'est pas un contrôle fiscal complet : c'est un premier filtre avant dépôt ou reprise de dossier.
 */
final class FecAuditor
{
    private const COLONNES = [
        'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate', 'CompteNum', 'CompteLib',
        'CompAuxNum', 'CompAuxLib', 'PieceRef', 'PieceDate', 'EcritureLib', 'Debit', 'Credit',
        'EcritureLet', 'DateLet', 'ValidDate', 'Montantdevise', 'Idevise',
    ];

    private const MAX_ANOMALIES = 50;

    /**
     * @return array{lignes: int, ecritures: int, debit: float, credit: float, debut: ?string, fin: ?string, anomalies: list<string>, tronque: bool}
     */
    public function auditer(string $chemin): array
    {
        $anomalies = [];
        $tronque = false;
        $ajouter = function (string $msg) use (&$anomalies, &$tronque): void {
            if (count($anomalies) < self::MAX_ANOMALIES) {
                $anomalies[] = $msg;
            } else {
                $tronque = true;
            }
        };

        $h = fopen($chemin, 'rb');
        if (!$h) {
            return ['lignes' => 0, 'ecritures' => 0, 'debit' => 0.0, 'credit' => 0.0, 'debut' => null, 'fin' => null, 'anomalies' => ['Fichier illisible.'], 'tronque' => false];
        }

        $entete = $this->utf8(rtrim((string) fgets($h), "\r\n"));
        $entete = preg_replace('/^\xEF\xBB\xBF/', '', $entete) ?? $entete;
        $sep = str_contains($entete, "\t") ? "\t" : '|';
        $noms = array_map('trim', explode($sep, $entete));

        if (count($noms) !== count(self::COLONNES)) {
            $ajouter(sprintf('L’en-tête contient %d colonnes au lieu de %d.', count($noms), count(self::COLONNES)));
        }
        foreach (self::COLONNES as $i => $attendu) {
            if (!isset($noms[$i]) || strcasecmp($noms[$i], $attendu) !== 0) {
                $ajouter(sprintf('Colonne %d : « %s » attendue, « %s » trouvée.', $i + 1, $attendu, $noms[$i] ?? '(absente)'));
            }
        }

        $lignes = 0;
        $debitTotal = 0;
        $creditTotal = 0;
        $ecritures = [];
        $dates = [];

        while (($ligne = fgets($h)) !== false) {
            $ligne = rtrim($ligne, "\r\n");
            if ($ligne === '') {
                continue;
            }
            ++$lignes;
            $c = explode($sep, $ligne);

            if (count($c) !== count(self::COLONNES)) {
                $ajouter(sprintf('Ligne %d : %d champs au lieu de %d.', $lignes + 1, count($c), count(self::COLONNES)));
                continue;
            }

            $date = trim($c[3]);
            $dt = preg_match('/^\d{8}$/', $date) ? \DateTime::createFromFormat('!Ymd', $date) : false;
            if ($dt === false || $dt->format('Ymd') !== $date) {
                $ajouter(sprintf('Ligne %d : date d’écriture invalide (« %s », format AAAAMMJJ attendu).', $lignes + 1, $this->utf8($date)));
            } else {
                $dates[] = $date;
            }

            if (trim($c[4]) === '') {
                $ajouter(sprintf('Ligne %d : numéro de compte vide.', $lignes + 1));
            }

            $debit = $this->centimes($c[11]);
            $credit = $this->centimes($c[12]);
            if ($debit === null || $credit === null) {
                $ajouter(sprintf('Ligne %d : montant non numérique.', $lignes + 1));
                continue;
            }
            if ($debit !== 0 && $credit !== 0) {
                $ajouter(sprintf('Ligne %d : débit et crédit renseignés sur la même ligne.', $lignes + 1));
            }

            $debitTotal += $debit;
            $creditTotal += $credit;

            $cle = $this->utf8(trim($c[0])).' / '.$this->utf8(trim($c[2]));
            $ecritures[$cle] = ($ecritures[$cle] ?? 0) + $debit - $credit;
        }
        fclose($h);

        foreach ($ecritures as $cle => $solde) {
            if ($solde !== 0) {
                $ajouter(sprintf('Écriture %s déséquilibrée (écart de %s €).', $cle, number_format($solde / 100, 2, ',', ' ')));
            }
        }
        if ($debitTotal !== $creditTotal) {
            $ajouter(sprintf('Total des débits (%s €) différent du total des crédits (%s €).', number_format($debitTotal / 100, 2, ',', ' '), number_format($creditTotal / 100, 2, ',', ' ')));
        }
        if ($lignes === 0) {
            $ajouter('Aucune écriture dans le fichier.');
        }

        sort($dates);

        return [
            'lignes' => $lignes,
            'ecritures' => count($ecritures),
            'debit' => $debitTotal / 100,
            'credit' => $creditTotal / 100,
            'debut' => $dates ? $this->dateFr($dates[0]) : null,
            'fin' => $dates ? $this->dateFr($dates[count($dates) - 1]) : null,
            'anomalies' => $anomalies,
            'tronque' => $tronque,
        ];
    }

    /** Montant « 1 234,56 » ou « 1234.56 » en centimes entiers ; vide = 0 ; null si invalide. */
    private function centimes(string $valeur): ?int
    {
        $v = str_replace([' ', "\xC2\xA0"], '', trim($valeur));
        if ($v === '') {
            return 0;
        }
        $v = str_replace(',', '.', $v);

        return is_numeric($v) ? (int) round(((float) $v) * 100) : null;
    }

    private function dateFr(string $aaaammjj): string
    {
        return substr($aaaammjj, 6, 2).'/'.substr($aaaammjj, 4, 2).'/'.substr($aaaammjj, 0, 4);
    }

    private function utf8(string $s): string
    {
        return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
    }
}
