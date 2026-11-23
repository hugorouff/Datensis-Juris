<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Dossier
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'La raison sociale est obligatoire.')]
    private string $raisonSociale = '';

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $formeJuridique = null;

    #[ORM\Column(length: 9, nullable: true)]
    #[Assert\Regex(pattern: '/^\d{9}$/', message: 'Le SIREN doit contenir 9 chiffres.')]
    private ?string $siren = null;

    #[ORM\Column(type: 'decimal', precision: 14, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $capital = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $adresse = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $codePostal = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $ville = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $representantLegal = null;

    /** Ville du greffe d'immatriculation (RCS de …) */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $greffe = null;

    /** Date de clôture de l'exercice (seul le jour/mois importe) */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dateCloture = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class)]
    #[ORM\JoinTable(name: 'dossier_collaborateur')]
    private Collection $collaborateurs;

    /** @var Collection<int, Mission> */
    #[ORM\OneToMany(targetEntity: Mission::class, mappedBy: 'dossier', cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['updatedAt' => 'DESC'])]
    private Collection $missions;

    #[ORM\Column(nullable: true)]
    private ?bool $expertComptable = null;
    #[ORM\Column(nullable: true)]
    private ?bool $clientCabinet = null;
    #[ORM\Column(nullable: true)]
    private ?bool $confidentiel = null;

    public function getExpertComptable(): ?bool { return $this->expertComptable; }
    public function setExpertComptable(?bool $v): static { $this->expertComptable = $v; return $this; }
    public function getClientCabinet(): ?bool { return $this->clientCabinet; }
    public function setClientCabinet(?bool $v): static { $this->clientCabinet = $v; return $this; }
    public function getConfidentiel(): ?bool { return $this->confidentiel; }
    public function setConfidentiel(?bool $v): static { $this->confidentiel = $v; return $this; }

    public function __construct()
    {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->collaborateurs = new ArrayCollection();
        $this->missions = new ArrayCollection();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void { $this->updatedAt = new \DateTimeImmutable(); }

    public function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }

    public function getId(): ?int { return $this->id; }

    public function getRaisonSociale(): string { return $this->raisonSociale; }
    public function setRaisonSociale(?string $v): static { $this->raisonSociale = (string) $v; return $this; }

    public function getFormeJuridique(): ?string { return $this->formeJuridique; }
    public function setFormeJuridique(?string $v): static { $this->formeJuridique = $v; return $this; }

    public function getSiren(): ?string { return $this->siren; }
    public function setSiren(?string $v): static
    {
        $v = $v === null ? null : preg_replace('/\s+/', '', $v);
        $this->siren = $v === '' ? null : $v;

        return $this;
    }

    public function getSirenFormate(): string
    {
        return $this->siren ? trim(chunk_split($this->siren, 3, ' ')) : '';
    }

    public function getCapital(): ?string { return $this->capital; }
    public function setCapital(?string $v): static { $this->capital = $v; return $this; }

    public function getAdresse(): ?string { return $this->adresse; }
    public function setAdresse(?string $v): static { $this->adresse = $v; return $this; }

    public function getCodePostal(): ?string { return $this->codePostal; }
    public function setCodePostal(?string $v): static { $this->codePostal = $v; return $this; }

    public function getVille(): ?string { return $this->ville; }
    public function setVille(?string $v): static { $this->ville = $v; return $this; }

    public function getRepresentantLegal(): ?string { return $this->representantLegal; }
    public function setRepresentantLegal(?string $v): static { $this->representantLegal = $v; return $this; }

    public function getGreffe(): ?string { return $this->greffe; }
    public function setGreffe(?string $v): static { $this->greffe = $v; return $this; }

    public function getDateCloture(): ?\DateTimeImmutable { return $this->dateCloture; }
    public function setDateCloture(?\DateTimeImmutable $v): static { $this->dateCloture = $v; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    /** @return Collection<int, User> */
    public function getCollaborateurs(): Collection { return $this->collaborateurs; }
    public function addCollaborateur(User $u): static
    {
        if (!$this->collaborateurs->contains($u)) {
            $this->collaborateurs->add($u);
        }

        return $this;
    }
    public function removeCollaborateur(User $u): static { $this->collaborateurs->removeElement($u); return $this; }

    /** @return Collection<int, Mission> */
    public function getMissions(): Collection { return $this->missions; }

}
