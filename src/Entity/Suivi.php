<?php

namespace App\Entity;

use App\Enum\SuiviType;
use Doctrine\ORM\Mapping as ORM;

/** Ligne des onglets Signatures, Formalités et Archivage d'une mission. */
#[ORM\Entity]
class Suivi
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'suivis')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Mission $mission = null;

    #[ORM\Column(length: 20, enumType: SuiviType::class)]
    private SuiviType $type;

    #[ORM\Column(length: 255)]
    private string $libelle = '';

    #[ORM\Column(length: 20)]
    private string $statut = '';

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $echeance = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** Nom du fichier stocké dans var/archives/ (type ARCHIVE) */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $fichier = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $nomFichier = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(SuiviType $type)
    {
        $this->type = $type;
        $this->createdAt = new \DateTimeImmutable();
        $this->statut = (string) array_key_first($type->statuts());
    }

    public function getId(): ?int { return $this->id; }

    public function getMission(): ?Mission { return $this->mission; }
    public function setMission(?Mission $m): static { $this->mission = $m; return $this; }

    public function getType(): SuiviType { return $this->type; }

    public function getLibelle(): string { return $this->libelle; }
    public function setLibelle(string $l): static { $this->libelle = $l; return $this; }

    public function getStatut(): string { return $this->statut; }
    public function setStatut(string $s): static { $this->statut = $s; return $this; }

    public function getStatutLibelle(): string { return $this->type->statuts()[$this->statut] ?? $this->statut; }

    public function getEcheance(): ?\DateTimeImmutable { return $this->echeance; }
    public function setEcheance(?\DateTimeImmutable $e): static { $this->echeance = $e; return $this; }

    public function getNotes(): ?string { return $this->notes; }
    public function setNotes(?string $n): static { $this->notes = $n; return $this; }

    public function getFichier(): ?string { return $this->fichier; }
    public function setFichier(?string $f): static { $this->fichier = $f; return $this; }

    public function getNomFichier(): ?string { return $this->nomFichier; }
    public function setNomFichier(?string $n): static { $this->nomFichier = $n; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
