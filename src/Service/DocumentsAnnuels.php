<?php

namespace App\Service;

/** Enrichit les modèles annuels livrés, en conservant les textes personnalisés. */
final class DocumentsAnnuels
{
    public static function source(string $code, string $source): string
    {
        if ($code === 'affectation-sci-complet') {
            $source = str_replace('(d.report_anterieur + d.affectation_report)', 'd.report_apres', $source);
            $source = str_replace('Report à nouveau de l’exercice', 'Dotation au report à nouveau (résultat et mouvements des réserves)', $source);
        }
        if (in_array($code, ['affectation_resultat', 'fiche-cadrage-etats-financiers'], true)) {
            $source = str_replace(
                'd.resultat - d.affectation_reserves - d.dividendes',
                'd.resultat + d.report_anterieur + d.prelevement_reserves - d.reserve_legale - d.reserve_statutaire - d.affectation_reserves - d.dividendes',
                $source,
            );
        }
        $complement = match ($code) {
            'affectation_resultat' => <<<'TWIG'
<h3>Détail du projet d’affectation</h3>
<ul>
<li>Report antérieur : {{ d.report_anterieur|default(0)|number_format(2, ',', ' ') }} €</li>
<li>Prélèvement sur réserves : {{ d.prelevement_reserves|default(0)|number_format(2, ',', ' ') }} €</li>
<li>Dotation à la réserve légale : {{ d.reserve_legale|default(0)|number_format(2, ',', ' ') }} €</li>
<li>Dotation aux réserves statutaires : {{ d.reserve_statutaire|default(0)|number_format(2, ',', ' ') }} €</li>
{% if d.date_paiement_dividendes %}<li>Mise en paiement : {{ d.date_paiement_dividendes|date('d/m/Y') }}</li>{% endif %}
</ul>
TWIG,
            'pv-ago-comptes' => <<<'TWIG'
<h2>Précisions de l’assemblée</h2>
{% if d.date_ouverture %}<p>Exercice ouvert le {{ d.date_ouverture|date('d/m/Y') }}.</p>{% endif %}
{% if d.heure_ag %}<p>Heure de l’assemblée : {{ d.heure_ag }}.</p>{% endif %}
{% if d.date_convocation %}<p>Convocations adressées le {{ d.date_convocation|date('d/m/Y') }}.</p>{% endif %}
{% if d.modalites_convocation %}<p>Modalités et approbation des convocations : {{ d.modalites_convocation|nl2br }}</p>{% endif %}
{% if d.ordre_jour_complement %}<p>Ordre du jour complémentaire : {{ d.ordre_jour_complement|nl2br }}</p>{% endif %}
{% if d.pouvoirs_complement %}<p>Délégation de pouvoirs : {{ d.pouvoirs_complement|nl2br }}</p>{% endif %}
TWIG,
            'rapport-special-conventions' => <<<'TWIG'
{% if d.autres_conventions|length > 0 %}
<h2>Autres conventions déclarées</h2>
<table><tr><th>Objet</th><th>Bénéficiaire</th><th>Conditions</th></tr>
{% for c in d.autres_conventions %}<tr><td>{{ c.objet }}</td><td>{{ c.beneficiaire }}</td><td>{{ c.conditions }}</td></tr>{% endfor %}</table>
{% endif %}
TWIG,
            'fiche-cadrage-etats-financiers' => <<<'TWIG'
<h2>Détail complémentaire du cadrage</h2>
<p>Actif : {{ d.total_actif|default('Non renseigné') }} € ; passif : {{ d.total_passif|default('Non renseigné') }} €.</p>
{% for nom, lignes in {'Dettes': d.dettes, 'Créances': d.creances} %}
<h3>{{ nom }}</h3>
<table><tr><th>Tiers</th><th>Montant</th><th>Bénéficiaire</th></tr>
{% for l in lignes %}<tr><td>{{ l.nom }}</td><td>{{ l.montant }} €</td><td>{{ l.beneficiaire }}</td></tr>{% else %}<tr><td colspan="3">Non renseigné</td></tr>{% endfor %}</table>
{% endfor %}
<p>Salaires : {{ d.salaires_seuls|default('Non renseigné') }} € ; cotisations : {{ d.cotisations_salariales|default('Non renseigné') }} € ; avantages : {{ d.avantages|default('Non renseigné') }} €.</p>
<p>Valeur ajoutée : {{ d.valeur_ajoutee|default('Non renseigné') }} € ; effectif paie : {{ d.effectif_paie|default('Non renseigné') }}.</p>
<p>Observations et justification : {{ d.observations_cadrage|default('Non renseigné')|nl2br }}</p>
TWIG,
            default => '',
        };
        if (in_array($code, ['pv-ago-comptes', 'rapport-special-conventions'], true)) {
            $source = str_replace('d.comptes_courants|length > 0 or d.bail', 'd.comptes_courants|length > 0 or d.bail or d.autres_conventions|length > 0', $source);
        }
        if ($code === 'affectation_resultat') {
            $source = str_replace('en totalité au poste « report à nouveau ».', 'au poste « report à nouveau », dont le solde après affectation s’élève à {{ report|number_format(2, \',\', \' \') }} €.', $source);
            $source = str_replace('(d.autres_reserves_avant + d.affectation_reserves)', '(d.autres_reserves_avant + d.affectation_reserves - d.prelevement_reserves)', $source);
        }

        if ($complement !== '' && str_contains($source, '<div class="signature">')) {
            return str_replace('<div class="signature">', $complement.'<div class="signature">', $source);
        }

        return $source.$complement;
    }
}
