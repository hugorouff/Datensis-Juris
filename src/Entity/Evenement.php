<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Une ligne de la chronologie d'une mission. */
#[ORM\Entity]
class Evenement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'evenements')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Mission $mission;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $auteur;

    #[ORM\Column(length: 500)]
    private string $message;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Mission $mission, string $message, ?User $auteur = null)
    {
        $this->mission = $mission;
        $this->message = mb_substr($message, 0, 500);
        $this->auteur = $auteur;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getMission(): Mission { return $this->mission; }
    public function getAuteur(): ?User { return $this->auteur; }
    public function getMessage(): string { return $this->message; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
