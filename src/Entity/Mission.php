<?php

namespace App\Entity;

use App\Enum\MissionStatut;
use App\Enum\MissionType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Mission
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'missions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Dossier $dossier = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?MissionModele $modele = null;

    /** Catégorie (menu « Tableau de bord ») */
    #[ORM\Column(length: 40, enumType: MissionType::class)]
    private MissionType $type = MissionType::AUTRE;

    #[ORM\Column(length: 255)]
    private string $titre = '';

    #[ORM\Column(length: 20, enumType: MissionStatut::class)]
    private MissionStatut $statut = MissionStatut::A_COMPLETER;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $echeance = null;

    /** Réponses au questionnaire : nom du champ => valeur (ids pour les fiches) */
    #[ORM\Column(type: 'json')]
    private array $reponses = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, Document> */
    #[ORM\OneToMany(targetEntity: Document::class, mappedBy: 'mission', cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ordre' => 'ASC', 'id' => 'ASC'])]
    private Collection $documents;

    /** @var Collection<int, Suivi> */
    #[ORM\OneToMany(targetEntity: Suivi::class, mappedBy: 'mission', cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $suivis;

    /** @var Collection<int, Evenement> */
    #[ORM\OneToMany(targetEntity: Evenement::class, mappedBy: 'mission', cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC', 'id' => 'DESC'])]
    private Collection $evenements;

    public function __construct()
    {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->documents = new ArrayCollection();
        $this->suivis = new ArrayCollection();
        $this->evenements = new ArrayCollection();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void { $this->updatedAt = new \DateTimeImmutable(); }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
        $this->dossier?->touch();
    }

    public function getId(): ?int { return $this->id; }

    public function getDossier(): ?Dossier { return $this->dossier; }
    public function setDossier(?Dossier $d): static { $this->dossier = $d; return $this; }

    public function getModele(): ?MissionModele { return $this->modele; }
    public function setModele(?MissionModele $m): static { $this->modele = $m; return $this; }

    public function getType(): MissionType { return $this->type; }
    public function setType(MissionType $t): static { $this->type = $t; return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(?string $t): static { $this->titre = (string) $t; return $this; }

    public function getStatut(): MissionStatut { return $this->statut; }
    public function setStatut(MissionStatut $s): static { $this->statut = $s; return $this; }

    public function getEcheance(): ?\DateTimeImmutable { return $this->echeance; }
    public function setEcheance(?\DateTimeImmutable $e): static { $this->echeance = $e; return $this; }

    /** @return array<string, mixed> */
    public function getReponses(): array { return $this->reponses; }
    /** @param array<string, mixed> $r */
    public function setReponses(array $r): static { $this->reponses = $r; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    /** @return Collection<int, Document> */
    public function getDocuments(): Collection { return $this->documents; }

    /** @return Collection<int, Suivi> */
    public function getSuivis(): Collection { return $this->suivis; }

    /** @return Collection<int, Evenement> */
    public function getEvenements(): Collection { return $this->evenements; }

    public function aUnQuestionnaire(): bool
    {
        return $this->modele !== null && ($this->modele->getQuestionnaire() !== [] || $this->modele->getCategorie() === MissionType::JURIDIQUE_ANNUEL);
    }

    public function isEnRetard(): bool
    {
        return $this->echeance !== null
            && !$this->statut->estClos()
            && $this->echeance < new \DateTimeImmutable('today');
    }
}
