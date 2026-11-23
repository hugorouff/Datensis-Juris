<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Modèle d'acte : un texte Twig (contenu) + la liste des champs à saisir (champs).
 *
 * Format de "champs" : [{"name":"date_ag","label":"Date","type":"date","required":true}, ...]
 * Types : text, textarea, date, number, choice (avec "choices": ["A","B"])
 */
#[ORM\Entity]
#[UniqueEntity(fields: ['code'], message: 'Ce code existe déjà.')]
class ActeModele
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

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** @var list<array<string, mixed>> */
    #[ORM\Column(type: 'json')]
    private array $champs = [];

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

    /** @return list<array<string, mixed>> */
    public function getChamps(): array { return $this->champs; }
    /** @param list<array<string, mixed>> $c */
    public function setChamps(array $c): static { $this->champs = $c; return $this; }

    public function getContenu(): string { return $this->contenu; }
    public function setContenu(?string $c): static { $this->contenu = (string) $c; return $this; }

    public function isActif(): bool { return $this->actif; }
    public function setActif(bool $a): static { $this->actif = $a; return $this; }
}
