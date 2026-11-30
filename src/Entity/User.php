<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity(fields: ['email'], message: 'Cet email est déjà utilisé.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email = '';

    #[ORM\Column(length: 120)]
    private string $nom = '';

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    public function getId(): ?int { return $this->id; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): static { $this->email = $email; return $this; }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static { $this->nom = $nom; return $this; }

    public function getUserIdentifier(): string { return $this->email; }

    public const ROLES = ['ROLE_USER', 'ROLE_CHEF_CABINET', 'ROLE_ADMIN'];

    public function getRoles(): array
    {
        $roles = array_values(array_intersect(self::ROLES, $this->roles));
        return $roles ?: ['ROLE_USER'];
    }

    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_intersect(self::ROLES, $roles)) ?: ['ROLE_USER'];
        return $this;
    }

    public function hasLegalAccess(): bool
    {
        return in_array('ROLE_USER', $this->getRoles(), true) || in_array('ROLE_CHEF_CABINET', $this->getRoles(), true);
    }

    public function getAssignedRoles(): array { return $this->getRoles(); }
    public function setAssignedRoles(array $roles): static { return $this->setRoles($roles); }

    public function getRoleLabels(): array
    {
        return array_map(static fn(string $role): string => match ($role) {
            'ROLE_ADMIN' => 'Administrateur', 'ROLE_CHEF_CABINET' => 'Chef de cabinet', default => 'Collaborateur',
        }, $this->getRoles());
    }

    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): static { $this->password = $password; return $this; }

    public function eraseCredentials(): void {}

    public function getInitiales(): string
    {
        $parts = preg_split('/\s+/', trim($this->nom)) ?: [];
        $initiales = '';
        foreach (array_slice($parts, 0, 2) as $p) {
            $initiales .= mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $initiales ?: mb_strtoupper(mb_substr($this->email, 0, 1));
    }
}
