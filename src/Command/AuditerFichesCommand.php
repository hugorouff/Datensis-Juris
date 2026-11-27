<?php

namespace App\Command;

use App\Entity\Fiche;
use App\Entity\Mission;
use App\Service\QuestionnaireCatalogue;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:auditer-fiches', description: 'Repère les fiches historiques utilisées par les missions. Simulation par défaut.')]
final class AuditerFichesCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addOption('appliquer', null, InputOption::VALUE_NONE, 'Rattacher uniquement les fiches historiques utilisées dans une seule société.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $usages = [];
        foreach ($this->em->getRepository(Mission::class)->findAll() as $mission) {
            $dossier = $mission->getDossier();
            if (!$dossier) { continue; }
            foreach (QuestionnaireCatalogue::champs($mission->getModele()) as $champ) {
                if (!in_array($champ['type'] ?? '', ['personne', 'personnes'], true)) { continue; }
                foreach ((array) ($mission->getReponses()[$champ['name']] ?? []) as $id) {
                    if (is_numeric($id) && (int) $id > 0) { $usages[(int) $id][$dossier->getId()] = $dossier; }
                }
            }
        }
        $apply = $input->getOption('appliquer');
        $n = $conflicts = 0;
        foreach ($usages as $id => $dossiers) {
            $fiche = $this->em->find(Fiche::class, $id);
            if (!$fiche) {
                $output->writeln(sprintf('Fiche #%d : absente, vérification manuelle requise.', $id)); ++$conflicts; continue;
            }
            if (count($dossiers) !== 1 || ($fiche->getDossier() && !isset($dossiers[$fiche->getDossier()->getId()]))) {
                $output->writeln(sprintf('Fiche #%d : conflit entre sociétés #%s. Aucun changement.', $id, implode(', #', array_keys($dossiers)))); ++$conflicts; continue;
            }
            if (!$fiche->getDossier()) {
                $dossier = reset($dossiers);
                $output->writeln(sprintf('Fiche #%d -> société #%d (%s)', $id, $dossier->getId(), $apply ? 'rattachement' : 'simulation'));
                if ($apply) { $fiche->setDossier($dossier); }
                ++$n;
            }
        }
        if ($apply && $conflicts) {
            $this->em->clear();
            $output->writeln('Conflits détectés : aucun rattachement enregistré.');
            return Command::FAILURE;
        }
        if ($apply) { $this->em->flush(); }
        $output->writeln(sprintf('%d fiche(s) à rattacher / rattachée(s), %d conflit(s). Les fiches non utilisées restent dans le répertoire historique.', $n, $conflicts));
        return $conflicts ? Command::FAILURE : Command::SUCCESS;
    }
}
