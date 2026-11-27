<?php

namespace App\Entity\Radmin;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Table(name: 'auth')]
#[ORM\Entity(repositoryClass: \App\Entity\Radmin\UserRepository::class)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Column(type: 'string', length: 50, unique: true)]
    #[ORM\Id]
    private ?string $username = null;

    #[ORM\Column(type: 'string', length: 255)]
    private ?string $password = null;

    #[ORM\Column(type: 'string', length: 25)]
    private ?string $role = null;

    public function getUserIdentifier(): string
    {
        return (string) $this->username;
    }

    /**
     * Kept for templates and code that still call getUsername().
     */
    public function getUsername(): string
    {
        return $this->getUserIdentifier();
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function getRoles(): array
    {
        return $this->role ? [$this->role] : [];
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(?string $role): self
    {
        $this->role = $role;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    /**
     * Only identify the user in the session; never serialize the password hash.
     */
    public function __serialize(): array
    {
        return ['username' => $this->username, 'password' => $this->password !== null ? hash('crc32c', $this->password) : null];
    }

    public function __unserialize(array $data): void
    {
        $this->username = $data['username'] ?? null;
        $this->password = $data['password'] ?? null;
    }

    public function getId(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;

        return $this;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->username;
    }
}
