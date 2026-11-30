<?php

namespace App\Service;

use App\Entity\Clause;
use App\Entity\Document;
use App\Entity\DocumentModele;
use App\Entity\Dossier;
use App\Entity\Fiche;
use App\Entity\Mission;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Sandbox\SecurityPolicy;

/**
 * Produit les documents d'une mission à partir des modèles, du dossier et des réponses au questionnaire.
 *
 * Les modèles sont du Twig édité par des humains : ils s'exécutent dans un bac à sable
 * (balises, filtres et fonctions en liste blanche, aucun accès aux méthodes d'objets).
 */
final class DocumentGenerator
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Crée ou met à jour les documents de la mission. Les documents modifiés à la main ne sont pas écrasés.
     *
     * @return int nombre de documents (re)générés
     */
    public function generer(Mission $mission): int
    {
        $modele = $mission->getModele();
        if (!$modele) {
            return 0;
        }

        $contexte = $this->contexte($mission);
        $existants = [];
        foreach ($mission->getDocuments() as $doc) {
            $existants[$doc->getCle()] = $doc;
        }

        $vus = [];
        $ordre = 0;
        $compteur = 0;

        foreach ($this->definitions($mission) as $def) {
            if (!$this->applicable($def, $contexte['d'])) { continue; }
            $dm = $this->modele((string) ($def['modele'] ?? ''), true);
            if (!$dm) {
                continue;
            }

            foreach ($this->cibles($def, $contexte['d']) as $cible) {
                $vars = $contexte + ['personne' => $cible];
                $cle = $dm->getCode().($cible ? ':'.($cible['id'] ?? substr(hash('sha256', json_encode($cible)), 0, 24)) : '');
                $vus[$cle] = true;

                $doc = $existants[$cle] ?? null;
                if ($doc?->isModifie()) {
                    $doc->setOrdre(++$ordre);
                    continue;
                }
                if (!$doc) {
                    $doc = (new Document())->setMission($mission)->setCle($cle);
                    $mission->getDocuments()->add($doc);
                    $this->em->persist($doc);
                }

                try {
                    $contenu = $this->contenu($dm, $vars);
                    $titre = $this->rendre($dm->getTitre(), $vars, false);
                    $description = $dm->getDescription() ? $this->rendre($dm->getDescription(), $vars, false) : null;
                } catch (TwigError $e) {
                    $contenu = '<p><em>Erreur dans le modèle : '.htmlspecialchars($e->getRawMessage()).'</em></p>';
                    $titre = $dm->getCode();
                    $description = null;
                }

                if (!empty($mission->getReponses()['_fec_source']) && $mission->getStatut() === \App\Enum\MissionStatut::A_COMPLETER) {
                    $contenu = '<p><strong>PROJET NON VALIDÉ — données FEC et informations juridiques à contrôler.</strong></p>'.$contenu;
                }
                $doc->setTitre($titre)
                    ->setDescription($description)
                    ->setGroupe((string) ($def['groupe'] ?? 'Documents'))
                    ->setOrdre(++$ordre)
                    ->setContenu($contenu);
                ++$compteur;
            }
        }

        // Retire les documents qui ne sont plus produits (ex. un associé retiré), sauf s'ils ont été modifiés
        foreach ($existants as $cle => $doc) {
            if (!isset($vus[$cle]) && !$doc->isModifie()) {
                $mission->getDocuments()->removeElement($doc);
                $this->em->remove($doc);
            }
        }

        return $compteur;
    }

    private function definitions(Mission $mission): array
    {
        $m = $mission->getModele();
        $definitions = $m && DossierCreation::actif($m) ? DossierCreation::documents($m) : ($m?->getDocuments() ?? []);
        if (ParcoursAnnuel::actif($m) && !empty($mission->getReponses()['_fec_source']) && !in_array(FecMissions::DOCUMENT_SYNTHESE,array_column($definitions,'modele'),true)) {
            $definitions[] = ['modele'=>FecMissions::DOCUMENT_SYNTHESE,'groupe'=>'Synthèse et contrôles FEC'];
        }
        return $definitions;
    }

    private function applicable(array $def, array $d): bool
    {
        if (($def['modele'] ?? '') === 'creation-statuts-publics' && ($d['documents_anonymises'] ?? null) === 'Non') { return false; }
        if (isset($def['formes']) && !in_array($d['forme'] ?? '', $def['formes'], true)) { return false; }
        return empty($def['si_reponse']) || ($d[$def['si_reponse']] ?? null) === ($def['valeur'] ?? 'Oui');
    }

    private function modele(string $code, bool $persist): ?DocumentModele
    {
        $modele = $this->em->getRepository(DocumentModele::class)->findOneBy(['code' => $code]);
        if ($modele) { return $modele->isActif() ? $modele : null; }
        $modele = DossierCreation::modele($code);
        if ($modele && $persist) { $this->em->persist($modele); }
        return $modele;
    }

    private function contenu(DocumentModele $modele, array $vars): string
    {
        $public = $modele->getCode() === 'creation-statuts-publics';
        if ($public) {
            $prive = $this->modele('statuts', false);
            if ($prive) {
                $trame = str_replace("{{ d.date_signature|date('d/m/Y') }}", "{% if d.date_signature %}{{ d.date_signature|date('d/m/Y') }}{% else %}Date à préciser{% endif %}", $prive->getContenu());
                $publicHtml = $this->rendre($trame, DossierCreation::publicContexte($vars));
                $vars['creation_statuts_publics'] = new Markup(DossierCreation::occulter($publicHtml, $vars), 'UTF-8');
            }
        }
        $source = DocumentsAnnuels::source($modele->getCode(), $modele->getContenu());
        $source = str_replace("{{ d.date_signature|date('d/m/Y') }}", "{% if d.date_signature %}{{ d.date_signature|date('d/m/Y') }}{% else %}Date à préciser{% endif %}", $source);
        $rendu = $this->rendre($source, $public ? DossierCreation::publicContexte($vars) : $vars);
        return $public ? DossierCreation::occulter($rendu, $vars) : $rendu;
    }

    /** Projets en lecture seule : aucune création en base, à partir des réponses sauvegardées. */
    public function projets(Mission $mission): array
    {
        $contexte = $this->contexte($mission);
        $existants = [];
        foreach ($mission->getDocuments() as $doc) { $existants[$doc->getCle()] = $doc; }
        $projets = [];
        foreach ($this->definitions($mission) as $def) {
            if (!$this->applicable($def, $contexte['d'])) { continue; }
            $m = $this->modele((string) ($def['modele'] ?? ''), false);
            if (!$m) { continue; }
            foreach ($this->cibles($def, $contexte['d']) as $personne) {
                $vars = $contexte + ['personne' => $personne];
                $cle = $m->getCode().($personne ? ':'.($personne['id'] ?? substr(hash('sha256', json_encode($personne)), 0, 24)) : '');
                if (isset($existants[$cle]) && $existants[$cle]->isModifie()) {
                    $projets[$cle] = $existants[$cle];
                    continue;
                }
                try {
                    $titre = $this->rendre($m->getTitre(), $vars, false);
                    $contenu = $this->contenu($m, $vars);
                } catch (TwigError $e) {
                    $titre = $m->getCode();
                    $contenu = '<p>Modèle à corriger : '.htmlspecialchars($e->getRawMessage()).'</p>';
                }
                if (!empty($mission->getReponses()['_fec_source']) && $mission->getStatut() === \App\Enum\MissionStatut::A_COMPLETER) {
                    $contenu = '<p><strong>PROJET NON VALIDÉ — données FEC et informations juridiques à contrôler.</strong></p>'.$contenu;
                }
                $projets[$cle] = (new Document())->setMission($mission)->setCle($cle)->setGroupe($def['groupe'] ?? 'Documents')->setTitre($titre)->setContenu($contenu);
            }
        }
        foreach ($existants as $cle => $doc) {
            if ($doc->isModifie() && !isset($projets[$cle])) { $projets[$cle] = $doc; }
        }
        return $projets;
    }

    /**
     * Rend une source Twig dans le bac à sable.
     *
     * @param array<string, mixed> $vars
     *
     * @throws TwigError
     */
    public function rendre(string $source, array $vars, bool $html = true): string
    {
        return $this->bacASable($source, $html)->render('t', $vars);
    }

    /** Vérifie qu'une source compile. Retourne le message d'erreur, ou null si tout va bien. */
    public function valider(string $source): ?string
    {
        try {
            $this->bacASable($source, true)->load('t');
        } catch (TwigError $e) {
            return $e->getRawMessage();
        }

        return null;
    }

    private function bacASable(string $source, bool $html): Environment
    {
        $policy = new SecurityPolicy(
            ['if', 'for', 'set'],
            ['escape', 'e', 'date', 'number_format', 'upper', 'lower', 'capitalize', 'title', 'default', 'nl2br', 'abs', 'length', 'join', 'first', 'last', 'trim'],
            [], // méthodes d'objets : aucune
            [], // propriétés d'objets : aucune
            [], // fonctions : aucune
        );

        $env = new Environment(new ArrayLoader(['t' => $source]), [
            'autoescape' => $html ? 'html' : false,
            'strict_variables' => false,
        ]);
        $env->addExtension(new SandboxExtension($policy, true));

        return $env;
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return list<array<string, mixed>|null> [null] = un seul document ; sinon une personne par document
     */
    private function cibles(array $def, array $d): array
    {
        if (empty($def['par'])) {
            return [null];
        }

        $liste = $d[(string) $def['par']] ?? [];
        if (!is_array($liste)) {
            return [];
        }
        if (isset($liste['id'])) { // champ "personne" (une seule)
            $liste = [$liste];
        }
        $liste = array_values(array_filter($liste, 'is_array'));

        if (!empty($def['si_champ'])) {
            $champ = (string) $def['si_champ'];
            $motif = mb_strtolower((string) ($def['si_contient'] ?? ''));
            $liste = array_values(array_filter(
                $liste,
                static fn (array $p): bool => str_contains(mb_strtolower((string) ($p[$champ] ?? '')), $motif),
            ));
        }

        return $liste;
    }

    /** @return array<string, mixed> */
    public function contexte(Mission $mission): array
    {
        $reponses = DossierQuestionnaire::proposer($mission->getDossier(), QuestionnaireCatalogue::champs($mission->getModele()), $mission->getReponses());
        $d = [];

        foreach (QuestionnaireCatalogue::champs($mission->getModele()) as $champ) {
            $nom = $champ['name'] ?? null;
            if (!$nom) {
                continue;
            }
            $val = $reponses[$nom] ?? null;
            $d[$nom] = match ($champ['type'] ?? 'text') {
                'personnes' => $this->fiches((array) $val, $mission->getDossier()),
                'personne' => $val ? ($this->fiches([$val], $mission->getDossier())[0] ?? null) : null,
                'lignes' => is_array($val) ? $val : [],
                default => $val,
            };
        }

        if (DossierCreation::actif($mission->getModele())) {
            if (empty($d['dirigeants_creation'])) {
                $d['dirigeants_creation'] = empty($d['dirigeant']) ? [] : [$d['dirigeant']];
            }
            foreach ($d['biens_tva'] as $i => &$bien) {
                $bien['id'] = 'bien-'.substr(hash('sha256', (string) ($bien['reference'] ?? '').':'.$i), 0, 24);
            }
            unset($bien);
        }

        $dBrut = $d;
        $affectation = null;
        if (ParcoursAnnuel::actif($mission->getModele())) {
            $affectation = AffectationResultat::analyser($reponses);
            $d['prelevement_reserves'] = $affectation['prelevement'] / 100;
            $d['reserve_legale'] = $affectation['reserve_legale_totale'] / 100;
            $d['reserve_statutaire'] = $affectation['contractuelles_totales'] / 100;
            $d['reserve_reglementee'] = $affectation['reglementees_totales'] / 100;
            $d['affectation_report'] = ((AffectationResultat::centimes($reponses['affectation_report'] ?? 0) ?? 0) + (AffectationResultat::centimes($reponses['reserves_vers_report'] ?? 0) ?? 0)) / 100;
            $d['autres_reserves_apres'] = $affectation['reserve_apres'] === null ? null : $affectation['reserve_apres'] / 100;
            $d['report_apres'] = $affectation['report_apres'] / 100;
        }

        $base = [
            'dossier' => $this->variablesDossier($mission->getDossier()),
            'd' => $d,
            'd_brut' => $dBrut,
            'fec' => $reponses['_fec_source'] ?? [],
            'affectation' => $affectation,
            'today' => (new \DateTimeImmutable())->format('d/m/Y'),
        ];
        $base['clauses'] = $this->clauses($base);

        return $base;
    }

    /**
     * @param list<mixed> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function fiches(array $ids, ?Dossier $dossier): array
    {
        if ($ids === []) {
            return [];
        }

        $trouvees = [];
        foreach ($this->em->getRepository(Fiche::class)->findBy(['id' => $ids, 'dossier' => $dossier]) as $f) {
            $trouvees[$f->getId()] = $f->variables();
        }

        if (count($trouvees) !== count(array_unique($ids))) {
            throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Des fiches historiques doivent être rattachées au dossier avant de générer les documents.');
        }
        $res = [];
        foreach ($ids as $id) {
            if (isset($trouvees[$id])) {
                $res[] = $trouvees[$id];
            }
        }

        return $res;
    }

    /**
     * @param array<string, mixed> $base
     *
     * @return array<string, Markup>
     */
    private function clauses(array $base): array
    {
        $res = [];
        foreach ($this->em->getRepository(Clause::class)->findAll() as $c) {
            try {
                $html = $this->rendre(DocumentsAnnuels::source($c->getCode(), $c->getContenu()), $base);
            } catch (TwigError) {
                $html = '<em>[clause '.htmlspecialchars($c->getCode()).' : erreur]</em>';
            }
            $res[$c->getCode()] = new Markup($html, 'UTF-8'); // Markup : n'est pas échappé une 2e fois
        }

        return $res;
    }

    /** @return array<string, mixed> */
    private function variablesDossier(?Dossier $d): array
    {
        if (!$d) {
            return [];
        }

        return [
            'raison_sociale' => $d->getRaisonSociale(),
            'forme_juridique' => $d->getFormeJuridique(),
            'siren' => $d->getSirenFormate(),
            'capital' => (float) ($d->getCapital() ?? 0),
            'adresse' => $d->getAdresse(),
            'code_postal' => $d->getCodePostal(),
            'ville' => $d->getVille(),
            'greffe' => $d->getGreffe(),
            'representant_legal' => $d->getRepresentantLegal(),
            'date_cloture' => $d->getDateCloture()?->format('d/m'),
        ];
    }
}
