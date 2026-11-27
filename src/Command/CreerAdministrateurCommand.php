<?php
namespace App\Command;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
#[AsCommand(name:'app:creer-administrateur', description:'Crée un administrateur depuis le terminal, sans modifier les comptes existants.')]
final class CreerAdministrateurCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly UserPasswordHasherInterface $hasher) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$input->isInteractive()) { $output->writeln('Mode interactif requis.'); return Command::FAILURE; }
        $helper = $this->getHelper('question');
        $email = mb_strtolower(trim((string) $helper->ask($input,$output,new Question('Adresse mail : '))));
        $nom = trim((string) $helper->ask($input,$output,new Question('Nom complet : ')));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($email)>180 || $nom==='' || mb_strlen($nom)>120) { $output->writeln('Nom ou adresse invalide.'); return Command::FAILURE; }
        if ($this->em->getRepository(User::class)->createQueryBuilder('u')->andWhere('LOWER(u.email) = :email')->setParameter('email',$email)->setMaxResults(1)->getQuery()->getOneOrNullResult()) { $output->writeln('Un compte existe déjà. Aucun changement.'); return Command::FAILURE; }
        $q = (new Question('Mot de passe (12 caractères minimum) : '))->setHidden(true)->setHiddenFallback(false);
        $password = (string) $helper->ask($input,$output,$q);
        $confirmation = (string) $helper->ask($input,$output,(new Question('Confirmer : '))->setHidden(true)->setHiddenFallback(false));
        if (mb_strlen($password)<12 || mb_strlen($password)>128 || $password!==$confirmation) { $output->writeln('Mot de passe invalide ou différent.'); return Command::FAILURE; }
        $user = (new User())->setEmail($email)->setNom($nom)->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->hasher->hashPassword($user,$password));
        $this->em->persist($user); $this->em->flush();
        $output->writeln('Administrateur créé.'); return Command::SUCCESS;
    }
}
