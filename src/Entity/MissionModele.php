<?php

namespace App\Entity;

use App\Enum\MissionType;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Type de mission (ex. « Statuts constitutifs »).
 *
 * questionnaire : liste de champs
 *   [{"name":"denomination","label":"Dénomination","type":"text","required":true}, ...]
 *   types : text, textarea, date, number, choice (+ "choices"), personne, personnes (+ "fiche": "personne_physique")
 *
 * documents : documents à produire, dans l'ordre
 *   [{"modele":"statuts-sas","groupe":"Statuts et annexes"},
 *    {"modele":"declaration-conjoint","groupe":"Statuts et annexes","par":"associes","si_champ":"regime_matrimonial","si_contient":"communauté"}]
 *   "par" : génère un document par personne du champ indiqué (filtrable avec si_champ / si_contient).
 */
#[ORM\Entity]
#[UniqueEntity(fields: ['code'], message: 'Ce code existe déjà.')]
class MissionModele
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[a-z0-9-]+$/', message: 'Minuscules, chiffres et tirets uniquement.')]
    private string $code = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $nom = '';

    #[ORM\Column(length: 40, enumType: MissionType::class)]
    private MissionType $categorie = MissionType::AUTRE;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: 'json')]
    private array $questionnaire = [];

    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: 'json')]
    private array $documents = [];

    #[ORM\Column]
    private bool $actif = true;

    public function getId(): ?int { return $this->id; }

    public function getCode(): string { return $this->code; }
    public function setCode(?string $c): static { $this->code = (string) $c; return $this; }

    public function getNom(): string { return $this->nom; }
    public function setNom(?string $n): static { $this->nom = (string) $n; return $this; }

    public function getCategorie(): MissionType { return $this->categorie; }
    public function setCategorie(MissionType $c): static { $this->categorie = $c; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $d): static { $this->description = $d; return $this; }

    /** @return list<array<string, mixed>> */
    public function getQuestionnaire(): array { return $this->questionnaire; }
    /** @param list<array<string, mixed>> $q */
    public function setQuestionnaire(array $q): static { $this->questionnaire = $q; return $this; }

    /** @return list<array<string, mixed>> */
    public function getDocuments(): array { return $this->documents; }
    /** @param list<array<string, mixed>> $d */
    public function setDocuments(array $d): static { $this->documents = $d; return $this; }

    public function isActif(): bool { return $this->actif; }
    public function setActif(bool $a): static { $this->actif = $a; return $this; }
}
