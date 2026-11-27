<?php

namespace App\Entity;

use App\Enum\FicheType;
use Doctrine\ORM\Mapping as ORM;

/** Fiche de la Base de données (personne physique/morale, organisme, banque). Champs dans "donnees". */
#[ORM\Entity]
#[ORM\Index(columns: ['type'])]
#[ORM\Index(name: 'IDX_FICHE_DOSSIER', columns: ['dossier_id'])]
class Fiche
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Dossier::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Dossier $dossier = null;

    #[ORM\Column(length: 30, enumType: FicheType::class)]
    private FicheType $type;

    #[ORM\Column(length: 255)]
    private string $libelle = '';

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $donnees = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(FicheType $type)
    {
        $this->type = $type;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getDossier(): ?Dossier { return $this->dossier; }
    public function setDossier(?Dossier $dossier): static { $this->dossier = $dossier; return $this; }

    public function getId(): ?int { return $this->id; }
    public function getType(): FicheType { return $this->type; }
    public function getLibelle(): string { return $this->libelle; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    /** @return array<string, mixed> */
    public function getDonnees(): array { return $this->donnees; }

    /** @param array<string, mixed> $donnees */
    public function setDonnees(array $donnees): static
    {
        $this->donnees = $donnees;
        $this->libelle = $this->type->libelleFrom($donnees);
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    /**
     * Variables exposées aux modèles de documents.
     *
     * @return array<string, mixed>
     */
    public function variables(): array
    {
        $vars = ['id' => $this->id, 'libelle' => $this->libelle] + $this->donnees;

        if ($this->type === FicheType::PERSONNE_PHYSIQUE) {
            $vars['nom_complet'] = trim(($this->donnees['civilite'] ?? '').' '.($this->donnees['prenom'] ?? '').' '.mb_strtoupper((string) ($this->donnees['nom'] ?? '')));
        }

        return $vars;
    }
}
