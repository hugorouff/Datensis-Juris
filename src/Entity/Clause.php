<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Clause réutilisable. Dans un modèle : {{ clauses.mon_code }}. Le contenu peut lui-même utiliser les variables. */
#[ORM\Entity]
#[UniqueEntity(fields: ['code'], message: 'Ce code existe déjà.')]
class Clause
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[a-z0-9_]+$/', message: 'Minuscules, chiffres et underscores uniquement (pas de tiret).')]
    private string $code = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $titre = '';

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $categorie = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    private string $contenu = '';

    public function getId(): ?int { return $this->id; }

    public function getCode(): string { return $this->code; }
    public function setCode(?string $c): static { $this->code = (string) $c; return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(?string $t): static { $this->titre = (string) $t; return $this; }

    public function getCategorie(): ?string { return $this->categorie; }
    public function setCategorie(?string $c): static { $this->categorie = $c; return $this; }

    public function getContenu(): string { return $this->contenu; }
    public function setContenu(?string $c): static { $this->contenu = (string) $c; return $this; }
}
