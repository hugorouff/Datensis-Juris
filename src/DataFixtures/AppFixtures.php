<?php

namespace App\DataFixtures;

use App\Entity\Clause;
use App\Entity\DocumentModele;
use App\Entity\Dossier;
use App\Entity\Evenement;
use App\Entity\Fiche;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Entity\User;
use App\Enum\FicheType;
use App\Enum\MissionStatut;
use App\Enum\MissionType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données de démonstration. À NE PAS charger en production.
 * Personnes et sociétés fictives. Les modèles de documents sont des EXEMPLES SIMPLIFIÉS :
 * faites-les relire et adapter par un juriste avant tout usage réel.
 */
class AppFixtures extends Fixture
{
    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $om): void
    {
        // ---------- Utilisateurs ----------
        $admin = (new User())->setEmail('admin@exemple.fr')->setNom('Admin Démo')->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($this->hasher->hashPassword($admin, 'admin1234'));
        $collab = (new User())->setEmail('collab@exemple.fr')->setNom('Camille Martin');
        $collab->setPassword($this->hasher->hashPassword($collab, 'collab1234'));
        $om->persist($admin);
        $om->persist($collab);

        // ---------- Base de données ----------
        $fiches = [
            [FicheType::PERSONNE_PHYSIQUE, ['civilite' => 'Mme', 'nom' => 'Martin', 'prenom' => 'Alice', 'date_naissance' => '1985-03-12', 'lieu_naissance' => 'Bourges', 'nationalite' => 'française', 'profession' => 'architecte', 'adresse' => '12 rue des Tilleuls', 'code_postal' => '18500', 'ville' => 'Mehun-sur-Yèvre', 'email' => 'alice.martin@exemple.fr', 'regime_matrimonial' => 'Marié(e) sous le régime de la communauté légale', 'conjoint' => 'Bernard Martin']],
            [FicheType::PERSONNE_PHYSIQUE, ['civilite' => 'M.', 'nom' => 'Benali', 'prenom' => 'Karim', 'date_naissance' => '1990-07-02', 'lieu_naissance' => 'Orléans', 'nationalite' => 'française', 'profession' => 'consultant', 'adresse' => '4 place du Marché', 'code_postal' => '18000', 'ville' => 'Bourges', 'email' => 'karim.benali@exemple.fr', 'regime_matrimonial' => 'Célibataire']],
            [FicheType::PERSONNE_PHYSIQUE, ['civilite' => 'Mme', 'nom' => 'Lambert', 'prenom' => 'Sophie', 'date_naissance' => '1978-11-25', 'lieu_naissance' => 'Tours', 'nationalite' => 'française', 'profession' => 'chef d’entreprise', 'adresse' => '8 allée des Marronniers', 'code_postal' => '37000', 'ville' => 'Tours', 'regime_matrimonial' => 'Marié(e) sous le régime de la séparation de biens', 'conjoint' => 'Paul Lambert']],
            [FicheType::PERSONNE_MORALE, ['raison_sociale' => 'Holding Exemple SAS', 'forme_juridique' => 'SAS', 'siren' => '100000010', 'capital' => 10000, 'rcs_ville' => 'Orléans', 'adresse' => '2 rue Jean Jaurès', 'code_postal' => '45000', 'ville' => 'Orléans', 'representant' => 'Karim Benali']],
            [FicheType::PERSONNE_MORALE, ['raison_sociale' => 'Cabinet Exemple Conseil', 'forme_juridique' => 'SARL', 'siren' => '100000020', 'capital' => 8000, 'rcs_ville' => 'Bourges', 'adresse' => '3 rue du Commerce', 'code_postal' => '18000', 'ville' => 'Bourges', 'representant' => 'Hélène Durand']],
            [FicheType::ORGANISME, ['nom' => 'Greffe du tribunal de commerce de Bourges', 'type' => 'Greffe du tribunal de commerce', 'ville' => 'Bourges']],
            [FicheType::ORGANISME, ['nom' => 'INPI – Guichet unique', 'type' => 'INPI']],
            [FicheType::BANQUE, ['nom' => 'Banque Exemple', 'ville' => 'Paris', 'bic' => 'EXMPFRPP']],
        ];
        foreach ($fiches as [$type, $donnees]) {
            $om->persist((new Fiche($type))->setDonnees($donnees));
        }

        // ---------- Clausier ----------
        foreach ([
            ['objet_social', 'Objet social', 'Statuts', '<p>La société a pour objet, en France et à l’étranger : {{ d.objet }}.</p><p>Et plus généralement, toutes opérations industrielles, commerciales, financières, civiles, mobilières ou immobilières pouvant se rattacher directement ou indirectement à cet objet ou à tout objet similaire ou connexe.</p>'],
            ['duree_societe', 'Durée de la société', 'Statuts', '<p>La durée de la société est fixée à {{ d.duree }} années à compter de son immatriculation au registre du commerce et des sociétés, sauf dissolution anticipée ou prorogation.</p>'],
            ['exercice_social', 'Exercice social', 'Statuts', '<p>L’exercice social commence le 1er janvier et se termine le 31 décembre de chaque année. Par exception, le premier exercice social débutera à l’immatriculation de la société et se terminera le 31 décembre de l’année suivante.</p>'],
            ['affectation_resultat', 'Texte de la résolution d’affectation du résultat', 'Assemblées', <<<'TWIG'
{% set report = d.resultat - d.affectation_reserves - d.dividendes %}
{% if d.resultat >= 0 %}
<p>L’assemblée générale constate que les comptes de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }} font ressortir un bénéfice de {{ d.resultat|number_format(2, ',', ' ') }} €.</p>
<p>Elle décide de l’affecter de la manière suivante :</p>
<ul>
<li>en « autres réserves » : {{ d.affectation_reserves|number_format(2, ',', ' ') }} € ; le solde du poste « autres réserves », qui s’élevait à {{ d.autres_reserves_avant|number_format(2, ',', ' ') }} €, est ainsi porté à {{ (d.autres_reserves_avant + d.affectation_reserves)|number_format(2, ',', ' ') }} € ;</li>
<li>en dividendes distribués aux associés : {{ d.dividendes|number_format(2, ',', ' ') }} € ;</li>
<li>en report à nouveau : {{ report|number_format(2, ',', ' ') }} €.</li>
</ul>
{% else %}
<p>L’assemblée générale constate que les comptes de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }} font ressortir une perte de {{ d.resultat|abs|number_format(2, ',', ' ') }} €. Elle décide de l’affecter en totalité au poste « report à nouveau ».</p>
{% endif %}
TWIG],
        ] as [$code, $titre, $cat, $contenu]) {
            $om->persist((new Clause())->setCode($code)->setTitre($titre)->setCategorie($cat)->setContenu($contenu));
        }

        // ---------- Modèles de documents ----------
        $enteteSociete = <<<'TWIG'
<p class="center"><strong>{{ d.denomination|upper }}</strong><br>
{{ d.forme }} au capital de {{ d.capital|number_format(2, ',', ' ') }} €<br>
Siège social : {{ d.siege }}</p>
TWIG;

        $om->persist((new DocumentModele())->setCode('retroplanning-creation')
            ->setTitre('Rétroplanning de la création d’entreprise')
            ->setDescription('Rétroplanning de la création d’entreprise')
            ->setContenu(<<<'TWIG'
<h1>RÉTROPLANNING DE LA CRÉATION<br>{{ d.denomination|upper }}</h1>
<p>Signature des statuts prévue le {{ d.date_signature|date('d/m/Y') }}. Étapes habituelles, à adapter au dossier :</p>
<ol>
<li>Rédaction et relecture des statuts et de leurs annexes.</li>
<li>Dépôt du capital sur un compte bancaire (ou compte de dépôt chez un notaire) et obtention de l’attestation de dépôt des fonds.</li>
<li>Signature des statuts par tous les associés.</li>
<li>Publication de l’annonce légale de constitution dans un journal habilité.</li>
<li>Dépôt du dossier d’immatriculation (formalité d’entreprise).</li>
<li>Réception de l’extrait d’immatriculation et ouverture définitive du compte bancaire.</li>
</ol>
TWIG));

        $om->persist((new DocumentModele())->setCode('statuts')
            ->setTitre('Statuts')
            ->setDescription('Statuts de l’entreprise')
            ->setContenu($enteteSociete.<<<'TWIG'

<h1>STATUTS</h1>
<p>Les soussignés :</p>
<ul>
{% for a in d.associes %}<li>{{ a.nom_complet }}{% if a.date_naissance %}, né(e) le {{ a.date_naissance|date('d/m/Y') }}{% endif %}{% if a.lieu_naissance %} à {{ a.lieu_naissance }}{% endif %}{% if a.nationalite %}, de nationalité {{ a.nationalite }}{% endif %}, demeurant {{ a.adresse }}, {{ a.code_postal }} {{ a.ville }}{% if a.regime_matrimonial %}, {{ a.regime_matrimonial|lower }}{% endif %}</li>{% endfor %}
</ul>
<p>ont établi, ainsi qu’il suit, les statuts de la société qu’ils vont constituer.</p>

<h2>Article 1 – Forme</h2>
<p>Il est formé entre les propriétaires des titres ci-après créés une société de forme {{ d.forme }}, régie par les dispositions légales et réglementaires en vigueur ainsi que par les présents statuts.</p>

<h2>Article 2 – Dénomination</h2>
<p>La société a pour dénomination : {{ d.denomination }}.</p>

<h2>Article 3 – Objet</h2>
{{ clauses.objet_social }}

<h2>Article 4 – Siège social</h2>
<p>Le siège social est fixé à : {{ d.siege }}.</p>

<h2>Article 5 – Durée</h2>
{{ clauses.duree_societe }}

<h2>Article 6 – Capital social</h2>
<p>Le capital social est fixé à la somme de {{ d.capital|number_format(2, ',', ' ') }} euros.</p>

<h2>Article 7 – Direction</h2>
<p>La société est dirigée par {{ d.dirigeant.nom_complet }}, nommé(e) pour une durée indéterminée.</p>

<h2>Article 8 – Exercice social</h2>
{{ clauses.exercice_social }}

<div class="signature">
<p>Fait à {{ dossier.ville }}, le {{ d.date_signature|date('d/m/Y') }}</p>
{% for a in d.associes %}<p>{{ a.nom_complet }}</p>{% endfor %}
</div>
TWIG));

        $om->persist((new DocumentModele())->setCode('etat-actes-accomplis')
            ->setTitre('État des actes accomplis pour la société')
            ->setDescription('Annexe – État des actes accomplis pour la société')
            ->setContenu($enteteSociete.<<<'TWIG'

<h1>ANNEXE – ÉTAT DES ACTES ACCOMPLIS<br>POUR LE COMPTE DE LA SOCIÉTÉ EN FORMATION</h1>
{% if d.actes_accomplis %}
<p>{{ d.actes_accomplis|nl2br }}</p>
{% else %}
<p>Aucun acte n’a été accompli pour le compte de la société en formation avant la signature des statuts.</p>
{% endif %}
<div class="signature"><p>Fait à {{ dossier.ville }}, le {{ d.date_signature|date('d/m/Y') }}</p></div>
TWIG));

        $om->persist((new DocumentModele())->setCode('declaration-conjoint')
            ->setTitre('Déclaration du conjoint commun en bien de {{ personne.nom_complet }}')
            ->setDescription('Document portant renonciation du conjoint de {{ personne.nom_complet }} à la propriété de la moitié des titres souscrits')
            ->setContenu($enteteSociete.<<<'TWIG'

<h1>DÉCLARATION DU CONJOINT COMMUN EN BIENS</h1>
<p>Je soussigné(e) {{ personne.conjoint|default('………………') }}, conjoint(e) de {{ personne.nom_complet }}, marié(e) sous un régime de communauté,</p>
<p>déclare avoir été informé(e) que mon conjoint utilise des biens communs pour souscrire des titres de la société {{ d.denomination }}, et renonce à revendiquer la qualité d’associé pour la moitié des titres ainsi souscrits.</p>
<div class="signature">
<p>Fait à {{ dossier.ville }}, le {{ d.date_signature|date('d/m/Y') }}</p>
<p>{{ personne.conjoint|default('Le conjoint') }}</p>
</div>
TWIG));

        $entetePv = <<<'TWIG'
<p class="center"><strong>{{ dossier.raison_sociale|upper }}</strong><br>
{{ dossier.forme_juridique }} au capital de {{ dossier.capital|number_format(2, ',', ' ') }} €<br>
Siège social : {{ dossier.adresse }}, {{ dossier.code_postal }} {{ dossier.ville }}<br>
SIREN {{ dossier.siren }}</p>
TWIG;

        $om->persist((new DocumentModele())->setCode('pv-ago-comptes')
            ->setTitre('PV d’assemblée générale ordinaire annuelle')
            ->setDescription('Approbation des comptes, affectation du résultat, conventions, rémunération du président, pouvoirs')
            ->setContenu($entetePv.<<<'TWIG'

<h1>PROCÈS-VERBAL DE L’ASSEMBLÉE GÉNÉRALE ORDINAIRE ANNUELLE<br>DU {{ d.date_ag|date('d/m/Y') }}</h1>

<h2>Informations préliminaires</h2>
<p>Le {{ d.date_ag|date('d/m/Y') }}, à {{ d.lieu }}, les associés de la société {{ dossier.raison_sociale }}, {{ dossier.forme_juridique }} au capital de {{ dossier.capital|number_format(2, ',', ' ') }} €, dont le siège social est situé {{ dossier.adresse }}, {{ dossier.code_postal }} {{ dossier.ville }}, immatriculée au registre du commerce et des sociétés de {{ dossier.greffe }} sous le numéro {{ dossier.siren }}, se sont réunis en assemblée générale ordinaire annuelle.</p>
<p><strong>Associés présents ou représentés :</strong></p>
<ul>{% for a in d.associes %}<li>{{ a.nom_complet }}</li>{% endfor %}</ul>
<p>L’assemblée est présidée par {{ d.president_assemblee.nom_complet }}, président de l’assemblée. Le président de l’assemblée constate que les associés présents ou représentés permettent à l’assemblée de délibérer valablement. Il dépose sur le bureau les comptes annuels de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }}, le rapport spécial sur les conventions visées à l’article L227-10 du Code de commerce et le texte des résolutions.</p>

<h2>Ordre du jour</h2>
<ol>
<li>Approbation des comptes annuels et clôture de l’exercice ;</li>
<li>Affectation du résultat de l’exercice ;</li>
<li>Approbation des conventions visées à l’article L227-10 du Code de commerce ;</li>
<li>Rémunération du président ;</li>
<li>Délégation de pouvoirs pour l’accomplissement des formalités.</li>
</ol>

<h2>Première résolution – Approbation des comptes annuels</h2>
<p>L’assemblée générale, après avoir pris connaissance des comptes annuels de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }}, approuve ces comptes tels qu’ils lui ont été présentés, faisant apparaître un total de bilan de {{ d.total_bilan|number_format(2, ',', ' ') }} €, des capitaux propres de {{ d.capitaux_propres|number_format(2, ',', ' ') }} € et {{ d.resultat >= 0 ? 'un bénéfice' : 'une perte' }} de {{ d.resultat|abs|number_format(2, ',', ' ') }} €. Elle prend acte de la clôture de l’exercice.</p>

<h2>Deuxième résolution – Affectation du résultat</h2>
{{ clauses.affectation_resultat }}

<h2>Troisième résolution – Conventions réglementées</h2>
{% if d.comptes_courants|length > 0 or d.bail %}
<p>L’assemblée générale, après avoir pris connaissance du rapport spécial sur les conventions visées à l’article L227-10 du Code de commerce, auquel il est expressément renvoyé pour la forme et le détail de ces conventions, approuve les conventions qui y sont mentionnées{% if d.bail %}, y compris le contrat de bail suivant : {{ d.bail }}{% endif %}.</p>
{% else %}
<p>L’assemblée générale, après avoir pris connaissance du rapport spécial, constate qu’aucune convention visée à l’article L227-10 du Code de commerce n’a été conclue au cours de l’exercice.</p>
{% endif %}

<h2>Quatrième résolution – Rémunération du président</h2>
<p>L’assemblée générale prend acte de la rémunération du président, {{ d.dirigeant.nom_complet|default(dossier.representant_legal) }}, au titre de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }}, et l’approuve :</p>
<ul>
<li>salaire brut : {{ d.remuneration_president|number_format(2, ',', ' ') }} € ;</li>
<li>cotisations obligatoires : {{ d.cotisations_obligatoires|number_format(2, ',', ' ') }} € ;</li>
<li>cotisations facultatives : {{ d.cotisations_facultatives|number_format(2, ',', ' ') }} €.</li>
</ul>

<h2>Cinquième résolution – Délégation de pouvoirs</h2>
<p>L’assemblée générale donne tous pouvoirs au porteur d’un original, d’une copie ou d’un extrait du présent procès-verbal pour accomplir toutes formalités de dépôt et de publicité.</p>

<p>Plus rien n’étant à l’ordre du jour, la séance est levée. Le présent procès-verbal est établi et signé par le président de l’assemblée.</p>
<div class="signature">
<p>Fait à {{ d.lieu }}, le {{ d.date_ag|date('d/m/Y') }}</p>
<p>Le président de l’assemblée : {{ d.president_assemblee.nom_complet }}</p>
</div>
TWIG));

        $om->persist((new DocumentModele())->setCode('attestation-conformite-pouvoir')
            ->setTitre('Attestation de conformité et pouvoir')
            ->setDescription('Certification des documents et mandat pour le dépôt des comptes')
            ->setContenu(<<<'TWIG'
<h1>ATTESTATION DE CONFORMITÉ ET POUVOIR</h1>

<h2>Le mandant (la société)</h2>
<p>La société <strong>{{ dossier.raison_sociale }}</strong>, {{ dossier.forme_juridique }} au capital de {{ dossier.capital|number_format(2, ',', ' ') }} €, dont le siège social est situé {{ dossier.adresse }}, {{ dossier.code_postal }} {{ dossier.ville }}, immatriculée au registre du commerce et des sociétés de {{ dossier.greffe }} sous le numéro {{ dossier.siren }}, représentée par {{ d.dirigeant.nom_complet|default(dossier.representant_legal) }}, dirigeant,</p>

<h2>Attestation de conformité</h2>
<p>atteste que les documents suivants, relatifs à l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }}, sont conformes aux originaux et aux décisions de l’assemblée générale ordinaire annuelle du {{ d.date_ag|date('d/m/Y') }} :</p>
<ul>
<li>les comptes annuels (bilan, compte de résultat et annexe) ;</li>
<li>le procès-verbal de l’assemblée générale ordinaire annuelle ;</li>
<li>le rapport spécial sur les conventions visées à l’article L227-10 du Code de commerce.</li>
</ul>

<h2>Pouvoir</h2>
<p>et donne pouvoir à <strong>{{ d.mandataire.raison_sociale|default(d.mandataire.nom_complet) }}</strong>, {{ d.mandataire.forme_juridique }} au capital de {{ d.mandataire.capital|number_format(2, ',', ' ') }} €, dont le siège social est situé {{ d.mandataire.adresse }}, {{ d.mandataire.code_postal }} {{ d.mandataire.ville }}, immatriculée au registre du commerce et des sociétés de {{ d.mandataire.rcs_ville }} sous le numéro {{ d.mandataire.siren }}, représentée par {{ d.mandataire.representant }} (le « mandataire »),</p>
<p>à l’effet d’accomplir, au nom et pour le compte de la société, les formalités de dépôt des comptes annuels et des documents qui les accompagnent, de signer tous documents utiles et d’en retirer récépissé.</p>
<p>Le mandataire déclare accepter le présent mandat.</p>

<div class="signature">
<p>Fait à {{ dossier.ville }}, le {{ d.date_ag|date('d/m/Y') }}</p>
<p>Le mandant : {{ d.dirigeant.nom_complet|default(dossier.representant_legal) }}</p>
<p>Le mandataire : {{ d.mandataire.representant }}, pour {{ d.mandataire.raison_sociale }}</p>
</div>
TWIG));

        $om->persist((new DocumentModele())->setCode('rapport-special-conventions')
            ->setTitre('Rapport spécial sur les conventions réglementées')
            ->setDescription('État des conventions visées par l’article L227-10 du Code de commerce')
            ->setContenu($entetePv.<<<'TWIG'

<h1>RAPPORT SPÉCIAL SUR LES CONVENTIONS RÉGLEMENTÉES</h1>
<p class="center"><strong>État des conventions visées par l’article L227-10 du Code de commerce</strong><br>Exercice clos le {{ d.exercice_clos|date('d/m/Y') }}</p>

{% if d.comptes_courants|length > 0 or d.bail %}
<p>Le présent rapport est présenté à l’assemblée générale ordinaire annuelle du {{ d.date_ag|date('d/m/Y') }}. Il recense les conventions suivantes :</p>
<table>
<tr><th>Convention</th><th>Solde au {{ d.exercice_clos|date('d/m/Y') }}</th><th>Rémunération</th><th>Bénéficiaire</th></tr>
{% for c in d.comptes_courants %}
<tr><td>Compte courant : {{ c.nom|default('(sans nom)') }}{% if c.sens %} ({{ c.sens|lower }}){% endif %}</td><td>{{ c.montant|number_format(2, ',', ' ') }} €</td><td>{{ c.remuneration == 'Rémunéré' ? 'Compte rémunéré' : 'Compte non rémunéré' }}</td><td>{{ c.beneficiaire }}</td></tr>
{% endfor %}
{% if d.bail %}<tr><td colspan="4">Contrat de bail : {{ d.bail }}</td></tr>{% endif %}
</table>
{% else %}
<p>Aucune convention visée à l’article L227-10 du Code de commerce n’a été conclue ou poursuivie au cours de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }}.</p>
{% endif %}

<div class="signature">
<p>Fait à {{ dossier.ville }}, le {{ d.date_ag|date('d/m/Y') }}</p>
<p>{{ d.dirigeant.nom_complet|default(dossier.representant_legal) }}</p>
</div>
TWIG));

        $om->persist((new DocumentModele())->setCode('fiche-cadrage-etats-financiers')
            ->setTitre('Fiche de cadrage des états financiers')
            ->setDescription('Document interne : rapprochement des états financiers, de la liasse fiscale et de la paie')
            ->setContenu(<<<'TWIG'
<h1>FICHE DE CADRAGE DES ÉTATS FINANCIERS</h1>
<p class="center"><strong>{{ dossier.raison_sociale|upper }}</strong> – exercice clos le {{ d.exercice_clos|date('d/m/Y') }}<br>Document interne de contrôle, non destiné au dépôt.</p>

<h2>1. Comptes annuels : bilan (actif / passif) et compte de résultat</h2>
<table>
<tr><th>Poste</th><th>Montant (€)</th></tr>
<tr><td>Total général du bilan</td><td>{{ d.total_bilan|number_format(2, ',', ' ') }}</td></tr>
<tr><td>Montant des capitaux propres</td><td>{{ d.capitaux_propres|number_format(2, ',', ' ') }}</td></tr>
<tr><td>Résultat de l’exercice</td><td>{{ d.resultat|number_format(2, ',', ' ') }}</td></tr>
<tr><td>Chiffre d’affaires</td><td>{{ d.chiffre_affaires|number_format(2, ',', ' ') }}</td></tr>
</table>

<h2>2. Détail de l’actif : dettes et créances – comptes courants (C/C)</h2>
<table>
<tr><th>Nom</th><th>Montant (€)</th><th>Bénéficiaire</th></tr>
{% for c in d.comptes_courants %}
<tr><td>{{ c.nom }}</td><td>{{ c.montant|number_format(2, ',', ' ') }}</td><td>{{ c.beneficiaire }}</td></tr>
{% else %}
<tr><td colspan="3">Aucun compte courant renseigné.</td></tr>
{% endfor %}
</table>

<h2>3. Détail du passif</h2>
{% set report = d.resultat - d.affectation_reserves - d.dividendes %}
<ul>
<li>Autres réserves avant affectation : {{ d.autres_reserves_avant|number_format(2, ',', ' ') }} € ; après affectation : {{ (d.autres_reserves_avant + d.affectation_reserves)|number_format(2, ',', ' ') }} €</li>
<li>Résultat de l’exercice : {{ d.resultat|number_format(2, ',', ' ') }} €</li>
<li>Dividendes votés (enregistrés en dette tant qu’ils ne sont pas versés) : {{ d.dividendes|number_format(2, ',', ' ') }} €</li>
<li>Report à nouveau issu de l’affectation : {{ report|number_format(2, ',', ' ') }} €</li>
<li>Total général : {{ d.total_bilan|number_format(2, ',', ' ') }} €</li>
<li>Montant des capitaux propres : {{ d.capitaux_propres|number_format(2, ',', ' ') }} €</li>
</ul>
{% if d.resultat >= 0 and report < 0 %}<p><strong>ÉCART : les affectations (réserves + dividendes) dépassent le bénéfice de {{ report|abs|number_format(2, ',', ' ') }} €.</strong></p>{% endif %}

<h2>4. Détail du compte de résultat</h2>
{% set ecart_paie = d.salaires_resultat - d.salaires_paie %}
<ul>
<li>Montant du chiffre d’affaires : {{ d.chiffre_affaires|number_format(2, ',', ' ') }} €</li>
<li>Salaires, cotisations et avantages (compte de résultat) : {{ d.salaires_resultat|number_format(2, ',', ' ') }} €</li>
<li>Total du journal de paie (à rapprocher, en sens contraire) : {{ d.salaires_paie|number_format(2, ',', ' ') }} €</li>
<li>Écart : {{ ecart_paie|number_format(2, ',', ' ') }} € – {% if ecart_paie|abs < 0.01 %}cohérent{% else %}<strong>À JUSTIFIER</strong>{% endif %}</li>
</ul>

<h2>5. Provisions</h2>
<ul><li>Provision pour amendes et pénalités : {{ d.provision_amendes|number_format(2, ',', ' ') }} €</li></ul>

<h2>6. Liasse fiscale</h2>
{% set ecart_liasse = d.total_bilan - d.total_liasse %}
<ul>
<li>Bilan simplifié – total général inscrit : {{ d.total_liasse|number_format(2, ',', ' ') }} € (total du bilan des comptes annuels : {{ d.total_bilan|number_format(2, ',', ' ') }} €)</li>
<li>Écart : {{ ecart_liasse|number_format(2, ',', ' ') }} € – {% if ecart_liasse|abs < 0.01 %}cohérent{% else %}<strong>À JUSTIFIER</strong>{% endif %}</li>
<li>Détermination des effectifs et de la valeur ajoutée – effectif : {{ d.effectif|default('non renseigné') }} (cadrage général à faire avec le journal de paie)</li>
</ul>
TWIG));

        $om->persist((new DocumentModele())->setCode('decision-associe-unique')
            ->setTitre('Décision de l’associé unique')
            ->setDescription('Approbation des comptes et affectation du résultat par l’associé unique')
            ->setContenu($entetePv.<<<'TWIG'

<h1>DÉCISION DE L’ASSOCIÉ UNIQUE<br>DU {{ d.date_decision|date('d/m/Y') }}</h1>
<p>Le soussigné, {{ d.associe_unique.nom_complet }}, associé unique de la société {{ dossier.raison_sociale }}, après avoir pris connaissance des comptes annuels de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }} et du rapport de gestion, prend les décisions suivantes.</p>

<h2>Première décision – Approbation des comptes</h2>
<p>L’associé unique approuve les comptes annuels de l’exercice clos le {{ d.exercice_clos|date('d/m/Y') }}, tels qu’ils lui ont été présentés, faisant apparaître {{ d.resultat >= 0 ? 'un bénéfice' : 'une perte' }} de {{ d.resultat|abs|number_format(2, ',', ' ') }} €.</p>

<h2>Deuxième décision – Affectation du résultat</h2>
<p>L’associé unique décide d’affecter {{ d.resultat >= 0 ? 'le bénéfice' : 'la perte' }} de l’exercice de la manière suivante : {{ d.affectation|lower }}.</p>

<h2>Troisième décision – Quitus</h2>
<p>L’associé unique donne quitus entier et sans réserve à {{ dossier.representant_legal }} pour l’accomplissement de sa mission au cours de l’exercice écoulé.</p>

<h2>Quatrième décision – Pouvoirs</h2>
<p>L’associé unique donne tous pouvoirs au porteur d’un original, d’une copie ou d’un extrait de la présente décision pour accomplir toutes les formalités de dépôt et de publicité.</p>

<div class="signature">
<p>Fait à {{ dossier.ville }}, le {{ d.date_decision|date('d/m/Y') }}</p>
<p>L’associé unique : {{ d.associe_unique.nom_complet }}</p>
</div>
TWIG));

        // ---------- Types de mission ----------
        $affectation = ['name' => 'affectation', 'label' => 'Affectation du résultat', 'type' => 'choice', 'choices' => ['Report à nouveau', 'Réserves', 'Distribution de dividendes']];
        $resultat = ['name' => 'resultat', 'label' => 'Résultat de l’exercice en € (négatif si perte)', 'type' => 'number'];
        $clos = ['name' => 'exercice_clos', 'label' => 'Date de clôture de l’exercice', 'type' => 'date'];

        $statuts = (new MissionModele())->setCode('statuts-constitutifs')->setNom('Statuts constitutifs')
            ->setCategorie(MissionType::FORMALITE)
            ->setDescription('Création d’une société : statuts, annexes et rétroplanning.')
            ->setQuestionnaire([
                ['name' => 'forme', 'label' => 'Forme juridique', 'type' => 'choice', 'choices' => ['SAS', 'SASU', 'SARL', 'EURL']],
                ['name' => 'denomination', 'label' => 'Dénomination sociale', 'type' => 'text'],
                ['name' => 'objet', 'label' => 'Objet social', 'type' => 'textarea', 'aide' => 'Complétez la phrase : « La société a pour objet… »'],
                ['name' => 'siege', 'label' => 'Adresse du siège social', 'type' => 'text'],
                ['name' => 'capital', 'label' => 'Capital social (€)', 'type' => 'number'],
                ['name' => 'duree', 'label' => 'Durée de la société (années)', 'type' => 'number', 'defaut' => 99],
                ['name' => 'associes', 'label' => 'Associés', 'type' => 'personnes', 'fiche' => 'personne_physique'],
                ['name' => 'dirigeant', 'label' => 'Dirigeant', 'type' => 'personne', 'fiche' => 'personne_physique'],
                ['name' => 'date_signature', 'label' => 'Date de signature des statuts', 'type' => 'date'],
                ['name' => 'actes_accomplis', 'label' => 'Actes accomplis pour la société en formation (facultatif)', 'type' => 'textarea', 'required' => false],
            ])
            ->setDocuments([
                ['modele' => 'retroplanning-creation', 'groupe' => 'Informations légales'],
                ['modele' => 'statuts', 'groupe' => 'Statuts et annexes'],
                ['modele' => 'etat-actes-accomplis', 'groupe' => 'Statuts et annexes'],
                ['modele' => 'declaration-conjoint', 'groupe' => 'Statuts et annexes', 'par' => 'associes', 'si_champ' => 'regime_matrimonial', 'si_contient' => 'communauté'],
            ]);
        $om->persist($statuts);

        $nombre = static fn (string $name, string $label, bool $requis = true, ?string $section = null): array
            => array_filter(['name' => $name, 'label' => $label, 'type' => 'number', 'required' => $requis ?: false, 'section' => $section], static fn ($v) => $v !== null);

        $ago = (new MissionModele())->setCode('approbation-comptes-ago')->setNom('Approbation des comptes annuels (AGOA – SAS)')
            ->setCategorie(MissionType::JURIDIQUE_ANNUEL)
            ->setDescription('PV d’assemblée générale ordinaire annuelle, attestation de conformité et pouvoir, rapport spécial (L227-10) et fiche de cadrage.')
            ->setQuestionnaire([
                ['name' => 'date_ag', 'label' => 'Date de l’assemblée', 'type' => 'date', 'section' => 'Assemblée'],
                ['name' => 'lieu', 'label' => 'Adresse de réunion de l’assemblée', 'type' => 'text'],
                ['name' => 'president_assemblee', 'label' => 'Président de l’assemblée', 'type' => 'personne', 'fiche' => 'personne_physique'],
                ['name' => 'associes', 'label' => 'Associés présents ou représentés', 'type' => 'personnes', 'fiche' => 'personne_physique'],
                ['name' => 'dirigeant', 'label' => 'Président de la société (dirigeant)', 'type' => 'personne', 'fiche' => 'personne_physique', 'required' => false, 'aide' => 'Si vide, le représentant légal du dossier est utilisé.'],

                ['name' => 'exercice_clos', 'label' => 'Date de clôture de l’exercice', 'type' => 'date', 'section' => 'Comptes annuels (états financiers)'],
                $nombre('total_bilan', 'Total général du bilan (actif = passif)'),
                $nombre('capitaux_propres', 'Montant des capitaux propres'),
                $nombre('resultat', 'Résultat de l’exercice (négatif si perte)'),
                $nombre('autres_reserves_avant', 'Solde du poste « Autres réserves » avant affectation', false),
                $nombre('chiffre_affaires', 'Montant du chiffre d’affaires', false),
                $nombre('salaires_resultat', 'Salaires, cotisations et avantages (compte de résultat)', false),
                $nombre('provision_amendes', 'Provision pour amendes et pénalités', false),

                $nombre('affectation_reserves', 'Part du bénéfice affectée aux autres réserves', false, 'Affectation du résultat'),
                $nombre('dividendes', 'Dividendes distribués (le cas échéant)', false),

                ['name' => 'comptes_courants', 'label' => 'Comptes courants (dettes et créances)', 'type' => 'lignes', 'section' => 'Conventions réglementées (article L227-10)',
                    'colonnes' => [
                        ['name' => 'nom', 'label' => 'Nom du compte courant', 'type' => 'text'],
                        ['name' => 'sens', 'label' => 'Nature', 'type' => 'choice', 'choices' => ['Dette de la société', 'Créance de la société']],
                        ['name' => 'montant', 'label' => 'Solde à la clôture (€)', 'type' => 'number'],
                        ['name' => 'remuneration', 'label' => 'Rémunération', 'type' => 'choice', 'choices' => ['Non rémunéré', 'Rémunéré']],
                        ['name' => 'beneficiaire', 'label' => 'Bénéficiaire de la convention', 'type' => 'text'],
                    ]],
                ['name' => 'bail', 'label' => 'Contrat de bail (bailleur, bien, loyer annuel)', 'type' => 'textarea', 'required' => false, 'aide' => 'Laissez vide s’il n’y a pas de bail conclu avec un associé ou un dirigeant.'],

                $nombre('remuneration_president', 'Salaire brut du président', false, 'Rémunération du président'),
                $nombre('cotisations_obligatoires', 'Cotisations obligatoires', false),
                $nombre('cotisations_facultatives', 'Cotisations facultatives', false),

                ['name' => 'mandataire', 'label' => 'Mandataire (dépôt des comptes)', 'type' => 'personne', 'fiche' => 'personne_morale', 'required' => false, 'section' => 'Attestation de conformité et pouvoir', 'aide' => 'À choisir dans Base de données › Personnes morales (le cabinet, par exemple).'],

                $nombre('total_liasse', 'Total général inscrit sur le bilan simplifié (liasse fiscale)', false, 'Cadrage avec la liasse fiscale et la paie'),
                $nombre('salaires_paie', 'Total salaires, cotisations et avantages du journal de paie', false),
                $nombre('effectif', 'Effectif (détermination des effectifs et de la valeur ajoutée)', false),
            ])
            ->setDocuments([
                ['modele' => 'pv-ago-comptes', 'groupe' => 'Documents de l’assemblée'],
                ['modele' => 'rapport-special-conventions', 'groupe' => 'Documents de l’assemblée'],
                ['modele' => 'attestation-conformite-pouvoir', 'groupe' => 'Dépôt des comptes'],
                ['modele' => 'fiche-cadrage-etats-financiers', 'groupe' => 'Contrôles internes'],
            ]);
        $om->persist($ago);

        $unique = (new MissionModele())->setCode('approbation-comptes-associe-unique')->setNom('Approbation des comptes (associé unique)')
            ->setCategorie(MissionType::JURIDIQUE_ANNUEL)
            ->setDescription('SASU et EURL : décision de l’associé unique.')
            ->setQuestionnaire([
                ['name' => 'date_decision', 'label' => 'Date de la décision', 'type' => 'date'],
                ['name' => 'associe_unique', 'label' => 'Associé unique', 'type' => 'personne', 'fiche' => 'personne_physique'],
                $clos, $resultat, $affectation,
            ])
            ->setDocuments([['modele' => 'decision-associe-unique', 'groupe' => 'Décisions de l’associé unique']]);
        $om->persist($unique);

        $annonce = (new MissionModele())->setCode('annonce-legale-suivi')->setNom('Annonce légale (suivi manuel)')
            ->setCategorie(MissionType::ANNONCE_LEGALE)
            ->setDescription('Suivi d’une publication : utilisez les onglets Formalités et Archivage.');
        $om->persist($annonce);

        // ---------- Dossiers et missions ----------
        $societes = [
            ['SAS Atelier du Cèdre', 'SAS', '100000001', '10000', '12 rue des Tilleuls', '18500', 'Mehun-sur-Yèvre', 'Alice Martin', '12-31', 'Bourges'],
            ['SARL Boulangerie des Halles', 'SARL', '100000002', '15000', '4 place du Marché', '18000', 'Bourges', 'Karim Benali', '06-30', 'Bourges'],
            ['SCI Les Marronniers', 'SCI', '100000003', '1500', '8 allée des Marronniers', '37000', 'Tours', 'Sophie Lambert', '12-31', 'Tours'],
            ['EURL Conseil & Co', 'EURL', null, '5000', '21 avenue de la Gare', '41000', 'Blois', null, '12-31', 'Blois'],
            ['SAS Nova Services', 'SAS', '100000005', '40000', '2 rue Jean Jaurès', '45000', 'Orléans', 'Karim Benali', '09-30', 'Orléans'],
        ];
        $dossiers = [];
        foreach ($societes as $i => [$nom, $forme, $siren, $capital, $adresse, $cp, $ville, $rep, $cloture, $greffe]) {
            $d = (new Dossier())
                ->setRaisonSociale($nom)->setFormeJuridique($forme)->setSiren($siren)->setCapital($capital)
                ->setAdresse($adresse)->setCodePostal($cp)->setVille($ville)->setRepresentantLegal($rep)->setGreffe($greffe)
                ->setDateCloture(new \DateTimeImmutable('2025-'.$cloture))
                ->addCollaborateur($i % 2 === 0 ? $admin : $collab);
            $om->persist($d);
            $dossiers[] = $d;
        }

        $missions = [
            [0, $statuts, MissionStatut::A_COMPLETER, '+10 days'],
            [4, $ago, MissionStatut::A_COMPLETER, '-10 days'],
            [2, $annonce, MissionStatut::EN_COURS, '+5 days'],
            [2, $annonce, MissionStatut::TERMINEE, null],
            [3, $unique, MissionStatut::A_COMPLETER, '+30 days'],
        ];
        foreach ($missions as [$idx, $modele, $statut, $delai]) {
            $m = (new Mission())->setDossier($dossiers[$idx])->setModele($modele)->setType($modele->getCategorie())
                ->setTitre($modele->getNom())->setStatut($statut)
                ->setEcheance($delai ? new \DateTimeImmutable($delai) : null);
            $om->persist($m);
            $om->persist(new Evenement($m, 'Mission créée : '.$modele->getNom(), $admin));
        }

        $om->flush();
    }
}
