<?php

namespace App\Entity;

use App\Enum\ActeStatut;
use Doctrine\ORM\Mapping as ORM;

/** Un acte généré : les données saisies + le PDF produit. */
#[ORM\Entity]
class Acte
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Dossier $dossier = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?ActeModele $modele = null;

    #[ORM\Column(length: 255)]
    private string $titre = '';

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $donnees = [];

    #[ORM\Column(length: 20, enumType: ActeStatut::class)]
    private ActeStatut $statut = ActeStatut::BROUILLON;

    /** Nom du fichier PDF dans var/actes/ */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $fichier = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }

    public function getId(): ?int { return $this->id; }

    public function getDossier(): ?Dossier { return $this->dossier; }
    public function setDossier(?Dossier $d): static { $this->dossier = $d; return $this; }

    public function getModele(): ?ActeModele { return $this->modele; }
    public function setModele(?ActeModele $m): static { $this->modele = $m; return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(string $t): static { $this->titre = $t; return $this; }

    /** @return array<string, mixed> */
    public function getDonnees(): array { return $this->donnees; }
    /** @param array<string, mixed> $d */
    public function setDonnees(array $d): static { $this->donnees = $d; return $this; }

    public function getStatut(): ActeStatut { return $this->statut; }
    public function setStatut(ActeStatut $s): static { $this->statut = $s; return $this; }

    public function getFichier(): ?string { return $this->fichier; }
    public function setFichier(?string $f): static { $this->fichier = $f; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getCreatedBy(): ?User { return $this->createdBy; }
    public function setCreatedBy(?User $u): static { $this->createdBy = $u; return $this; }
}
