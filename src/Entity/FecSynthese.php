<?php
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name:'fec_synthese')]
#[ORM\UniqueConstraint(name:'uniq_fec_dossier_cloture',columns:['dossier_id','cloture'])]
class FecSynthese
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(targetEntity:Dossier::class)]
    #[ORM\JoinColumn(nullable:false,onDelete:'CASCADE')]
    private Dossier $dossier;
    #[ORM\Column(type:'date_immutable')]
    private \DateTimeImmutable $cloture;
    #[ORM\Column(type:'json')]
    private array $donnees = [];
    public function __construct(Dossier $dossier, \DateTimeImmutable $cloture) { $this->dossier=$dossier; $this->cloture=$cloture; }
    public function getId(): ?int { return $this->id; }
    public function getDossier(): Dossier { return $this->dossier; }
    public function getCloture(): \DateTimeImmutable { return $this->cloture; }
    public function getDonnees(): array { return $this->donnees; }
    public function setDonnees(array $v): static { $this->donnees=$v; return $this; }
}
