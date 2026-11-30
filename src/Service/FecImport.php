<?php
namespace App\Service;

/** Import de synthèse du FEC commercial à plat, sans conservation des écritures nominatives. */
final class FecImport
{
    public function analyser(string $path, string $nom, ?string $siren): array
    {
        if (filesize($path) > 50 * 1024 * 1024) { throw new \InvalidArgumentException('Fichier limité à 50 Mo.'); }
        if (!preg_match('/^(\d{9})FEC(\d{8})(?:\.(?:txt|csv))?$/i', $nom, $m)) { throw new \InvalidArgumentException('Nom attendu : SIREN suivi de FEC et de la date de clôture AAAAMMJJ (.txt ou .csv).'); }
        if ($siren && $siren !== $m[1]) { throw new \InvalidArgumentException('Le SIREN du fichier ne correspond pas à celui du dossier.'); }
        $cloture = $this->date($m[2]);
        $h = fopen($path, 'rb');
        if (!$h) { throw new \InvalidArgumentException('Fichier illisible.'); }
        $comptes = []; $lignes = 0; $debit = 0; $credit = 0; $debut = null; $fin = null; $ouverture = null;
        try {
            $head = preg_replace('/^\xEF\xBB\xBF/', '', rtrim((string) fgets($h, 65537), "\r\n"));
            $sep = str_contains($head, "\t") ? "\t" : '|';
            $cols = array_map(static fn($v)=>strtolower(trim($v)), explode($sep, $head));
            $attendu = explode(' ', 'journalcode journallib ecriturenum ecrituredate comptenum comptelib compauxnum compauxlib pieceref piecedate ecriturelib debit credit ecriturelet datelet validdate montantdevise idevise');
            $sens = ($cols[11] ?? '') === 'montant' && ($cols[12] ?? '') === 'sens';
            if ($sens) { $attendu[11] = 'montant'; $attendu[12] = 'sens'; }
            if (array_slice($cols, 0, 18) !== $attendu) { throw new \InvalidArgumentException('En-tête FEC non reconnu : 18 premières colonnes réglementaires attendues.'); }
            while (($line = fgets($h, 65537)) !== false) {
                if (strlen($line) >= 65536) { throw new \InvalidArgumentException('Ligne trop longue.'); }
                $line = rtrim($line, "\r\n"); if ($line === '') { continue; }
                ++$lignes;
                $c = explode($sep, $line);
                if (count($c) !== count($cols)) { throw new \InvalidArgumentException('Nombre de colonnes invalide à la ligne '.($lignes+1).'.'); }
                $date = $this->date(trim($c[3]));
                if ($date > $cloture) { throw new \InvalidArgumentException('Écriture postérieure à la clôture du fichier.'); }
                if (preg_match('/^(AN|ANO|ANOUV|A-N)$/iD', trim($c[0]))) { $ouverture = $ouverture === null ? $date : min($ouverture, $date); }
                $debut = $debut === null ? $date : min($debut, $date); $fin = $fin === null ? $date : max($fin, $date);
                $num = trim($c[4]);
                if (!preg_match('/^\d{3}[A-Za-z0-9._-]{0,37}$/D', $num)) { throw new \InvalidArgumentException('Compte non reconnu à la ligne '.($lignes+1).'.'); }
                if ($sens) {
                    $v = $this->centimes($c[11]); $s = strtoupper(trim($c[12]));
                    if (!in_array($s, ['D','C','+1','1','-1'], true)) { throw new \InvalidArgumentException('Sens comptable invalide.'); }
                    $d = in_array($s, ['D','+1','1'], true) ? $v : 0; $cr = in_array($s, ['C','-1'], true) ? $v : 0;
                } else { $d = $this->centimes($c[11]); $cr = $this->centimes($c[12]); }
                if ($d !== 0 && $cr !== 0) { throw new \InvalidArgumentException('Débit et crédit simultanés à la ligne '.($lignes+1).'.'); }
                if (!isset($comptes[$num])) {
                    if (count($comptes) >= 5000) { throw new \InvalidArgumentException('Limite de 5 000 comptes distincts dépassée.'); }
                    // Ne conserve ni auxiliaires, ni libellés d'écriture ni références de pièces.
                    $comptes[$num] = ['compte'=>$num, 'debit'=>0, 'credit'=>0];
                }
                $comptes[$num]['debit'] += $d; $comptes[$num]['credit'] += $cr; $debit += $d; $credit += $cr;
                if (abs($debit) > 900000000000000 || abs($credit) > 900000000000000 || abs($comptes[$num]['debit']) > 900000000000000 || abs($comptes[$num]['credit']) > 900000000000000) { throw new \InvalidArgumentException('Montants cumulés trop importants.'); }
            }
        } finally { fclose($h); }
        if (!$lignes || $debit !== $credit) { throw new \InvalidArgumentException('FEC vide ou total des débits différent des crédits.'); }
        $indicateurs = ['capital_101'=>0,'charges_6'=>0,'produits_7'=>0,'resultat_120_129'=>0,'report_110_119'=>0,'reserves_106'=>0,'reserve_legale_1061'=>0,'autres_reserves_106'=>0,'associes_455'=>0,'dividendes_457'=>0,'ventes_70'=>0];
        foreach ($comptes as $c) {
            $n = $c['compte']; $solde = $c['credit'] - $c['debit'];
            foreach (['capital_101'=>['101'],'produits_7'=>['7'],'resultat_120_129'=>['120','129'],'report_110_119'=>['110','119'],'reserves_106'=>['106'],'associes_455'=>['455'],'dividendes_457'=>['457'],'ventes_70'=>['70']] as $k=>$prefixes) {
                foreach ($prefixes as $p) { if (str_starts_with($n,$p)) { $indicateurs[$k] += $solde; break; } }
            }
            if (str_starts_with($n,'1061')) { $indicateurs['reserve_legale_1061'] += $solde; } elseif (str_starts_with($n,'106')) { $indicateurs['autres_reserves_106'] += $solde; }
            if (str_starts_with($n,'6')) { $indicateurs['charges_6'] -= $solde; }
        }
        $indicateurs['resultat_calcule'] = $indicateurs['produits_7'] - $indicateurs['charges_6'];
        ksort($comptes, SORT_STRING);
        return ['siren'=>$m[1],'cloture'=>$cloture,'debut'=>$debut,'ouverture_identifiee'=>$ouverture === $debut ? $ouverture : null,'fin'=>$fin,'lignes'=>$lignes,'debit'=>$debit,'credit'=>$credit,'indicateurs'=>$indicateurs,'comptes'=>array_values($comptes),'sha256'=>hash_file('sha256',$path),'importe_le'=>(new \DateTimeImmutable())->format(DATE_ATOM)];
    }
    private function date(string $s): string
    {
        $d = preg_match('/^\d{8}$/D',$s) ? \DateTimeImmutable::createFromFormat('!Ymd',$s) : false;
        if (!$d || $d->format('Ymd') !== $s) { throw new \InvalidArgumentException('Date FEC invalide.'); }
        return $d->format('Y-m-d');
    }
    private function centimes(string $s): int
    {
        $s = str_replace([' ',"\xC2\xA0",','],['','','.'],trim($s));
        if ($s === '') { return 0; }
        if (!preg_match('/^([+-]?)(\d{1,12})(?:\.(\d{1,2}))?$/D',$s,$m)) { throw new \InvalidArgumentException('Montant FEC invalide (deux décimales maximum).'); }
        return ($m[1] === '-' ? -1 : 1) * ((int)$m[2]*100 + (int)str_pad($m[3] ?? '',2,'0'));
    }
}
