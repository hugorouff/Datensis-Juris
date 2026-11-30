<?php
namespace App\Command;

use App\Entity\DocumentModele;
use App\Entity\MissionModele;
use App\Enum\MissionType;
use App\Service\FecMissions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:fec:installer-modeles', description:'Ajoute les modèles de préparation annuelle et de synthèse FEC manquants sans écraser les modèles existants.')]
final class InstallerFecMissionsCommand extends Command
{
    public function __construct(private EntityManagerInterface $em) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $defs = [
            FecMissions::DOCUMENT_SYNTHESE => ['Synthèse comptable FEC — projet de travail', <<<'TWIG'
<h2>Synthèse comptable indicative</h2><p><strong>Document de travail non certifié — à rapprocher des comptes annuels.</strong></p>
<p>{{ dossier.raison_sociale }} · SIREN {{ dossier.siren }} · {{ dossier.forme_juridique }}</p>
{% if d.exercice_clos %}<p>Clôture : {{ d.exercice_clos|date('d/m/Y') }}</p>{% endif %}
{% if d.premiere_ecriture %}<p>Première écriture : {{ d.premiere_ecriture|date('d/m/Y') }}.</p>{% endif %}
{% if d.derniere_ecriture %}<p>Dernière écriture : {{ d.derniere_ecriture|date('d/m/Y') }}.</p>{% endif %}
<table><tr><th>Indicateur</th><th>Montant (€)</th></tr>
{% for nom, montant in {'Capital comptabilisé':d.capital_comptable,'Chiffre d’affaires':d.chiffre_affaires,'Produits':d.produits_total,'Charges':d.charges_total,'Résultat net':d.resultat,'Actif indicatif':d.total_actif,'Passif indicatif':d.total_passif,'Capitaux propres indicatifs':d.capitaux_propres,'Réserves':d.reserves_total,'Réserve légale existante':d.reserve_legale_avant,'Report antérieur':d.report_anterieur,'Immobilisations nettes':d.immobilisations_nettes,'Amortissements et dépréciations':d.amortissements_depreciations,'Stocks nets':d.stocks_nets,'Trésorerie classe 5':d.tresorerie_nette,'Banques':d.banque,'Caisse':d.caisse,'Emprunts':d.emprunts,'Achats':d.achats_nets,'Services extérieurs':d.services_exterieurs,'Charges de personnel':d.salaires_resultat,'Salaires':d.salaires_seuls,'Cotisations':d.cotisations_salariales,'Impôt sur les bénéfices':d.impot_benefices,'Dividendes déjà comptabilisés':d.dividendes_a_payer,'Comptes courants':d.comptes_courants_solde} %}
<tr><td>{{ nom }}</td><td>{% if montant is not null %}{{ montant|number_format(2, ',', ' ') }}{% else %}À renseigner{% endif %}</td></tr>{% endfor %}</table>
{% for nom, lignes in {'Dettes':d.dettes,'Créances':d.creances,'Comptes courants':d.comptes_courants} %}<h3>{{ nom }}</h3>{% for l in lignes %}<p>{{ l.nom }} : {{ l.montant|number_format(2, ',', ' ') }} € — {{ l.beneficiaire|default('Tiers à préciser') }}</p>{% else %}<p>Aucun détail proposé.</p>{% endfor %}{% endfor %}
<p>{{ d.observations_cadrage|default('Données à contrôler.') }}</p>
TWIG],
            'fec-preparation-approbation' => ['Préparation de l’approbation des comptes — trame de travail', <<<'TWIG'
<h2>Préparation de l’approbation des comptes</h2><p><strong>Trame interne à adapter à la forme sociale et aux statuts. Ne constitue pas un procès-verbal adopté.</strong></p>
<p>Société : {{ dossier.raison_sociale }} · {{ dossier.forme_juridique }} · SIREN {{ dossier.siren }}</p><p>Siège : {{ dossier.adresse }} {{ dossier.code_postal }} {{ dossier.ville }}.</p>
{% if d.exercice_clos %}<p>Clôture de l’exercice : {{ d.exercice_clos|date('d/m/Y') }}.</p>{% endif %}
<p>Résultat : {{ d.resultat|default('À préciser') }} € · Chiffre d’affaires : {{ d.chiffre_affaires|default('À préciser') }} €.</p>
<p>Organe compétent, convocations, participants, date, résolutions et votes : à vérifier et compléter avant rédaction du procès-verbal définitif.</p>
TWIG],
            'fec-preparation-affectation' => ['Préparation de l’affectation du résultat — trame de travail', <<<'TWIG'
<h2>Préparation de l’affectation du résultat</h2><p><strong>Projet non adopté — aucune affectation ni distribution n’est présumée.</strong></p>
<p>{{ dossier.raison_sociale }} · Résultat : {{ d.resultat|default('À préciser') }} €.</p><p>Report antérieur : {{ d.report_anterieur|default('À préciser') }} € · Réserve légale existante : {{ d.reserve_legale_avant|default('À préciser') }} € · Autres réserves : {{ d.autres_reserves_avant|default('À préciser') }} €.</p>
<p>Dotations, report, prélèvements et dividendes : à décider et valider sur la base des comptes annuels et des règles applicables.</p>
TWIG],
            'fec-preparation-pieces' => ['Pièces et démarches annuelles — liste de préparation', <<<'TWIG'
<h2>Pièces et démarches à préparer</h2><p>{{ dossier.raison_sociale }} — liste indicative, non constitutive d’une formalité effectuée.</p>
<ul><li>Rapprocher le FEC et les comptes annuels.</li><li>Vérifier l’identité de la société, les statuts, les dirigeants et les associés.</li><li>Vérifier l’organe compétent, les modalités de convocation et les échéances.</li><li>Préparer le projet d’affectation et les actes adaptés.</li><li>Vérifier les obligations de rapport, de signature et de dépôt applicables.</li></ul>
{% for p in d.pieces_attendues %}<p>{{ p.nom }} — {{ p.statut|default('À contrôler') }} : {{ p.notes|default('') }}</p>{% endfor %}
TWIG],
        ];
        $n = 0;
        foreach ($defs as $code=>[$titre,$contenu]) {
            if ($this->em->getRepository(DocumentModele::class)->findOneBy(['code'=>$code])) { continue; }
            $this->em->persist((new DocumentModele())->setCode($code)->setTitre($titre)->setContenu($contenu)->setDescription('Projet de travail à contrôler ; ne vaut pas acte juridique validé.'));
            ++$n;
        }
        if (!$this->em->getRepository(MissionModele::class)->findOneBy(['code'=>FecMissions::MODELE_GENERAL])) {
            $documents = [];
            foreach (array_keys($defs) as $code) { $documents[] = ['modele'=>$code,'groupe'=>'Préparation annuelle — projets']; }
            $this->em->persist((new MissionModele())->setCode(FecMissions::MODELE_GENERAL)->setNom('Préparation annuelle — comptes et projets de documents')->setCategorie(MissionType::JURIDIQUE_ANNUEL)
                ->setDescription('Trame commune de préparation lorsque le modèle spécifique à la forme sociale est indisponible.')
                ->setQuestionnaire([['name'=>'forme','label'=>'Forme juridique','type'=>'choice','choices'=>FecMissions::FORMES_GENERALES,'required'=>true]])->setDocuments($documents));
            ++$n;
        }
        $this->em->flush();
        $output->writeln(sprintf('<info>%d modèle(s) ajouté(s). Les modèles existants sont conservés.</info>',$n));
        return Command::SUCCESS;
    }
}
