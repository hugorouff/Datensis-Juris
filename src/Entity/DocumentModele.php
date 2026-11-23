<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Modèle d'un document : titre, description et contenu sont du Twig (en bac à sable).
 * Variables : dossier.*, d.* (réponses au questionnaire), personne.* (documents "par personne"),
 * clauses.<code>, today.
 */
#[ORM\Entity]
#[UniqueEntity(fields: ['code'], message: 'Ce code existe déjà.')]
class DocumentModele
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
    private string $titre = '';

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    private string $contenu = '';

    #[ORM\Column]
    private bool $actif = true;

    public function getId(): ?int { return $this->id; }

    public function getCode(): string { return $this->code; }
    public function setCode(?string $c): static { $this->code = (string) $c; return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(?string $t): static { $this->titre = (string) $t; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $d): static { $this->description = $d; return $this; }

    public function getContenu(): string { return $this->contenu; }
    public function setContenu(?string $c): static { $this->contenu = (string) $c; return $this; }

    public function isActif(): bool { return $this->actif; }
    public function setActif(bool $a): static { $this->actif = $a; return $this; }
}
