<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Un document produit pour une mission. Le contenu (HTML) est modifiable par l'utilisateur. */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Document
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'documents')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Mission $mission = null;

    /** Identifie le document dans la mission : code du modèle, + ":id" de la personne si "par personne" */
    #[ORM\Column(length: 120)]
    private string $cle = '';

    #[ORM\Column(length: 255)]
    private string $titre = '';

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 120)]
    private string $groupe = 'Documents';

    #[ORM\Column]
    private int $ordre = 0;

    #[ORM\Column(type: 'text')]
    private string $contenu = '';

    /** Vrai si l'utilisateur a modifié le texte : il ne sera plus écrasé à la régénération */
    #[ORM\Column]
    private bool $modifie = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(options: ['default'=>1])]
    private int $version = 1;
    public function getVersion(): int { return $this->version; }

    public function __construct() { $this->updatedAt = new \DateTimeImmutable(); }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void { $this->updatedAt = new \DateTimeImmutable(); ++$this->version; }

    public function getId(): ?int { return $this->id; }

    public function getMission(): ?Mission { return $this->mission; }
    public function setMission(?Mission $m): static { $this->mission = $m; return $this; }

    public function getCle(): string { return $this->cle; }
    public function setCle(string $c): static { $this->cle = $c; return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(string $t): static { $this->titre = $t; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $d): static { $this->description = $d; return $this; }

    public function getGroupe(): string { return $this->groupe; }
    public function setGroupe(string $g): static { $this->groupe = $g; return $this; }

    public function getOrdre(): int { return $this->ordre; }
    public function setOrdre(int $o): static { $this->ordre = $o; return $this; }

    public function getContenu(): string { return $this->contenu; }
    public function setContenu(string $c): static { $this->contenu = $c; return $this; }

    public function isModifie(): bool { return $this->modifie; }
    public function setModifie(bool $m): static { $this->modifie = $m; return $this; }

    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
