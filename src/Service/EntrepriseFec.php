<?php
namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Recherche publique limitée au SIREN, jamais au contenu comptable. */
final class EntrepriseFec
{
    public function __construct(private HttpClientInterface $http) {}

    public function rechercher(string $siren): array
    {
        if (!preg_match('/^\d{9}$/D', $siren)) { return []; }
        try {
            $data = $this->http->request('GET', 'https://recherche-entreprises.api.gouv.fr/search', [
                'query'=>['q'=>$siren, 'per_page'=>1], 'timeout'=>2, 'max_duration'=>3, 'max_redirects'=>0,
                'headers'=>['Accept'=>'application/json','User-Agent'=>'Datensis-Juris/1.0'],
            ])->toArray();
            foreach ($data['results'] ?? [] as $r) {
                if (($r['siren'] ?? null) === $siren) { return self::extraire($r); }
            }
        } catch (\Exception) { /* La saisie manuelle reste disponible. */ }
        return [];
    }

    public static function extraire(array $r): array
    {
        $s = $r['siege'] ?? [];
        $forme = match ((string) ($r['nature_juridique'] ?? '')) {
            '5710'=>'SAS', '5720'=>'SASU', '5499'=>'SARL', '5498'=>'EURL', '5599','5699'=>'SA', '6540'=>'SCI', '5202'=>'SNC', '1000'=>'Entreprise individuelle', default=>null,
        };
        $adresse = implode(' ', array_filter([$s['numero_voie'] ?? null,$s['indice_repetition'] ?? null,$s['type_voie'] ?? null,$s['libelle_voie'] ?? null]));
        if ($adresse === '' && !empty($s['adresse'])) { $adresse = (string) $s['adresse']; }
        $dirigeants = []; $mandats = [];
        foreach ($r['dirigeants'] ?? [] as $d) {
            if (!preg_match('/^(pr[ée]sident|g[ée]rant|directeur g[ée]n[ée]ral)$/iu', trim((string) ($d['qualite'] ?? '')))) { continue; }
            $nom = trim((string) ($d['denomination'] ?? implode(' ',array_filter([$d['prenoms'] ?? null,$d['nom'] ?? null]))));
            if ($nom !== '') {
                $dirigeants[] = $nom;
                $fonction = preg_match('/^pr/i', trim($d['qualite'])) ? 'Président' : (preg_match('/^g/i', trim($d['qualite'])) ? 'Gérant' : 'Directeur général');
                $mandats[] = ['identite'=>$nom,'fonction'=>$fonction];
            }
        }
        $identite = array_filter(['raison_sociale'=>$r['nom_raison_sociale'] ?? $r['nom_complet'] ?? null, 'forme_juridique'=>$forme, 'adresse'=>$adresse,'code_postal'=>$s['code_postal'] ?? null,'ville'=>$s['libelle_commune'] ?? null,'representant_legal'=>count(array_unique($dirigeants)) === 1 ? $dirigeants[0] : null,'siret'=>$s['siret'] ?? null,'ape'=>$r['activite_principale'] ?? null,'date_creation'=>$r['date_creation'] ?? null],static fn($v)=>is_string($v) && trim($v)!=='');
        if ($mandats) { $identite['mandats'] = $mandats; }
        return $identite;
    }
}
