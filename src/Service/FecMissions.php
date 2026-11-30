<?php
namespace App\Service;

use App\Entity\Dossier;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Enum\MissionStatut;
use Doctrine\ORM\EntityManagerInterface;

/** Prépare des missions en brouillon. Aucune signature, formalité ou décision n'est validée. */
final class FecMissions
{
    public const MODELE_GENERAL = 'approbation-comptes-preparation-generale';
    public const DOCUMENT_SYNTHESE = 'fiche-fec-synthese-indicative';
    public const FORMES_GENERALES = ['SAS','SASU','SARL','EURL','SA','SCI','SNC','SCP','SELARL','Société civile'];
    public function __construct(private EntityManagerInterface $em, private Chronologie $chronologie) {}

    public static function codeRecommande(?string $forme): ?string
    {
        return match (strtoupper(trim($forme ?? ''))) {
            'SAS' => 'approbation-comptes-ago',
            'SASU', 'EURL' => 'approbation-comptes-associe-unique',
            'SCI' => QuestionnaireSci::CODE,
            default => null,
        };
    }

    /** Modèles actifs. Les modèles annuels spécifiques à une autre forme sont exclus. */
    public function disponibles(Dossier $dossier): array
    {
        $recommande = self::codeRecommande($dossier->getFormeJuridique());
        $specifiques = ['approbation-comptes-ago', 'approbation-comptes-associe-unique', QuestionnaireSci::CODE];
        return array_values(array_filter($this->em->getRepository(MissionModele::class)->findBy(['actif'=>true],['nom'=>'ASC']),
            static fn(MissionModele $m): bool => (!in_array($m->getCode(),$specifiques,true) || $m->getCode() === $recommande)
                && ($m->getCode() !== self::MODELE_GENERAL || in_array($dossier->getFormeJuridique(),self::FORMES_GENERALES,true))));
    }

    public function recommande(Dossier $dossier): array
    {
        $code = self::codeRecommande($dossier->getFormeJuridique());
        $disponibles = $this->disponibles($dossier);
        $specifique = array_values(array_filter($disponibles,static fn(MissionModele $m): bool => $m->getCode() === $code));
        return $specifique ?: array_values(array_filter($disponibles,static fn(MissionModele $m): bool => $m->getCode() === self::MODELE_GENERAL));
    }

    /**
     * L'appelant fait le flush et, pour une société existante, verrouille son dossier dans une transaction.
     * N'écrase aucune réponse existante, même vide. Un brouillon sans exercice ne doit pas être dupliqué.
     * @param list<MissionModele> $modeles
     * @return array{creees:int,completees:int,ignorees:int,missions:list<Mission>}
     */
    public function preparer(Dossier $dossier, array $fec, array $modeles): array
    {
        if (!$dossier->getSiren() || $dossier->getSiren() !== ($fec['siren'] ?? null)) {
            throw new \InvalidArgumentException('Le FEC ne correspond pas au SIREN de cette société.');
        }
        $cloture = $fec['cloture'];
        $bilan = ['creees'=>0,'completees'=>0,'ignorees'=>0,'missions'=>[]];
        $existantes = $dossier->getId() ? $this->em->getRepository(Mission::class)->findBy(['dossier'=>$dossier]) : $dossier->getMissions()->toArray();
        foreach ($modeles as $modele) {
            if (!$modele->isActif()) { continue; }
            $annuel = ParcoursAnnuel::actif($modele);
            $propositions = self::propositions($dossier,$modele,$fec);
            $trouvee = null; $ambigue = false;
            foreach ($existantes as $m) {
                $autreCode = $m->getModele()?->getCode();
                $r = $m->getReponses();
                $date = $r['_fec_source']['cloture'] ?? $r['exercice_clos'] ?? null;
                $alternatifs = [self::MODELE_GENERAL,'approbation-comptes-ago','approbation-comptes-associe-unique',QuestionnaireSci::CODE];
                if ($autreCode !== $modele->getCode()) {
                    if ($annuel && in_array($autreCode,$alternatifs,true) && in_array($modele->getCode(),$alternatifs,true) && ($date === $cloture || !$date)) { $ambigue = true; }
                    continue;
                }
                if ($date === $cloture) { $trouvee = $m; break; }
                if (!$date || !$annuel) { $ambigue = true; }
            }
            if ($trouvee) {
                $r = $trouvee->getReponses();
                // Ne pas mélanger deux versions de la balance dans un même questionnaire.
                if ($trouvee->getStatut()->estClos() || !$trouvee->getDocuments()->isEmpty()
                    || (isset($r['_fec_source']['sha256']) && $r['_fec_source']['sha256'] !== $fec['sha256'])) {
                    ++$bilan['ignorees']; continue;
                }
                $fusion = $r + $propositions;
                if ($fusion === $r) { ++$bilan['ignorees']; continue; }
                $trouvee->setReponses($fusion); $trouvee->touch();
                $this->chronologie->log($trouvee,'Champs manquants préremplis depuis la synthèse FEC du '.$cloture.'. Les réponses existantes sont conservées.');
                ++$bilan['completees']; $bilan['missions'][] = $trouvee;
                continue;
            }
            if ($ambigue) { ++$bilan['ignorees']; continue; }
            $mission = (new Mission())->setDossier($dossier)->setModele($modele)->setType($modele->getCategorie())
                ->setTitre(mb_substr($modele->getNom(),0,$annuel ? 240 : 255).($annuel ? ' – '.$cloture : ''))->setStatut(MissionStatut::A_COMPLETER)->setReponses($propositions);
            $dossier->getMissions()->add($mission);
            $existantes[] = $mission;
            $this->em->persist($mission);
            $mission->touch();
            $this->chronologie->log($mission,'Mission préparée depuis la synthèse FEC du '.$cloture.' ; projets non validés, à contrôler.');
            ++$bilan['creees']; $bilan['missions'][] = $mission;
        }
        return $bilan;
    }

    public static function propositions(Dossier $dossier, MissionModele $modele, array $fec): array
    {
        $champs = QuestionnaireCatalogue::champs($modele);
        $annuel = ParcoursAnnuel::actif($modele);
        $cibles = $annuel ? $champs : array_values(array_filter($champs, static fn(array $c): bool => in_array($c['name'] ?? '', ['denomination','raison_sociale','denomination_sociale','nom_societe','forme','forme_juridique','adresse','adresse_siege','code_postal','ville','representant_legal','siret','ape','code_ape','naf','date_creation','mandats'],true)));
        $r = DossierQuestionnaire::proposer($dossier,$champs) + FecQuestionnaire::proposer($fec,$cibles);
        $r['_fec_source']['usage'] = $annuel ? 'comptable' : 'identite';
        if (!$annuel) { unset($r['_fec_source']['indicateurs']); }
        return $r;
    }

    /** Action explicite : complète uniquement les valeurs vides, sans remplacer zéro, Non ou une saisie. */
    public static function completerVides(array $r, array $propositions): array
    {
        foreach ($propositions as $cle=>$valeur) {
            if (!array_key_exists($cle,$r) || $r[$cle] === null || $r[$cle] === '' || $r[$cle] === []) { $r[$cle] = $valeur; }
        }
        return $r;
    }

    public static function message(array $bilan): string
    {
        return sprintf('%d mission(s) créée(s), %d complétée(s), %d conservée(s) sans modification. Les projets sont à relire avant validation.', $bilan['creees'],$bilan['completees'],$bilan['ignorees']);
    }
}
