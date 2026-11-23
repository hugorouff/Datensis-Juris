<?php

namespace App\Command;

use App\Entity\Dossier;
use App\Entity\DocumentModele;
use App\Entity\Mission;
use App\Entity\MissionModele;
use App\Enum\MissionType;
use App\Service\QuestionnaireSci;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:installer-questionnaire-sci', description: 'Ajoute le questionnaire SCI en 22 étapes et une reprise AGRD IMMO sans effacer les données existantes.')]
final class InstallerSciCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $modele = $this->em->getRepository(MissionModele::class)->findOneBy(['code' => QuestionnaireSci::CODE]);
        if (!$modele) {
            $modele = (new MissionModele())->setCode(QuestionnaireSci::CODE)->setNom('Approbation des comptes SCI — questionnaire complet (22 étapes)')->setCategorie(MissionType::JURIDIQUE_ANNUEL)->setQuestionnaire(QuestionnaireSci::champs());
            $modele->setDescription('Parcours SCI avec reprise des informations relevées. Les six dernières étapes sont des écrans locaux à vérifier avec la source.');
            $documents = [];
            foreach (['pv-sci-complet' => 'Procès-verbal SCI (projet)', 'rapport-sci-complet' => 'Rapport des conventions SCI (projet)', 'affectation-sci-complet' => 'Projet d’affectation du résultat', 'attestation-sci-complet' => 'Attestation et pouvoir SCI (projet)'] as $code => $titre) {
                $documents[] = ['modele' => $code, 'groupe' => 'Projets SCI à relire'];
                if (!$this->em->getRepository(DocumentModele::class)->findOneBy(['code' => $code])) {
                    $contenu = file_get_contents(dirname(__DIR__, 2).'/templates/modeles_sci/'.$code.'.twig');
                    $this->em->persist((new DocumentModele())->setCode($code)->setTitre($titre)->setContenu($contenu));
                }
            }
            $modele->setDocuments($documents);
            $this->em->persist($modele);
        }
        $dossier = $this->em->getRepository(Dossier::class)->findOneBy(['siren' => '884102872']);
        if (!$dossier) {
            $dossier = (new Dossier())->setRaisonSociale('SCI AGRD IMMO')->setFormeJuridique('SCI')->setSiren('884102872')->setCapital('1200.00')->setAdresse('19 RUE NATIONALE')->setCodePostal('37320')->setVille('ESVRES')->setGreffe('TOURS')->setDateCloture(new \DateTimeImmutable('2024-12-31'));
            $this->em->persist($dossier);
        }
        $titre = 'Approbation des comptes - 30/06/2025 — reprise SCI';
        if ($dossier->getId() === null || !$this->em->getRepository(Mission::class)->findOneBy(['dossier' => $dossier, 'titre' => $titre])) {
            $reponses = json_decode(file_get_contents(dirname(__DIR__, 2).'/config/reprise_agrd_immo.json'), true, 512, JSON_THROW_ON_ERROR);
            $mission = (new Mission())->setDossier($dossier)->setModele($modele)->setType(MissionType::JURIDIQUE_ANNUEL)->setTitre($titre)->setReponses($reponses);
            $this->em->persist($mission);
        }
        $this->em->flush();
        $output->writeln('Questionnaire SCI installé. Ouvrez Missions et dossiers > SCI AGRD IMMO > reprise SCI. Les réponses absentes et l’affectation restent à compléter.');

        return Command::SUCCESS;
    }
}
