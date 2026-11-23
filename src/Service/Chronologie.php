<?php

namespace App\Service;

use App\Entity\Evenement;
use App\Entity\Mission;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/** Écrit dans la chronologie d'une mission. L'appelant fait le flush. */
final class Chronologie
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public function log(Mission $mission, string $message): void
    {
        $user = $this->security->getUser();
        $evenement = new Evenement($mission, $message, $user instanceof User ? $user : null);
        $mission->getEvenements()->add($evenement);
        $this->em->persist($evenement);
    }
}
