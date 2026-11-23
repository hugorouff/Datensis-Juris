<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Registre interne du cabinet : paramètres, demandes, opérations et fiches. */
#[ORM\Entity]
#[ORM\Index(columns: ['rubrique'])]
class EntreeCabinet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40)]
    private string $rubrique = '';

    #[ORM\Column(length: 200)]
    private string $titre = '';

    #[ORM\Column(type: 'json')]
    private array $donnees = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $dateCreation;

    public function __construct() { $this->dateCreation = new \DateTimeImmutable(); }
    public function getId(): ?int { return $this->id; }
    public function getRubrique(): string { return $this->rubrique; }
    public function setRubrique(string $v): static { $this->rubrique = $v; return $this; }
    public function getTitre(): string { return $this->titre; }
    public function setTitre(string $v): static { $this->titre = $v; return $this; }
    public function getDonnees(): array { return $this->donnees; }
    public function setDonnees(array $v): static { $this->donnees = $v; return $this; }
    public function getDateCreation(): \DateTimeImmutable { return $this->dateCreation; }
}
