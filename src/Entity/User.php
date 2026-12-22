<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Delete;
use App\State\UserPasswordHasher;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[UniqueEntity(
    fields: ['email'],
    message: 'Un utilisateur ayant cette adresse email existe déjà'
)]
#[ApiResource(
    operations: [
        new Post(
            processor: UserPasswordHasher::class,
            denormalizationContext: ['groups' => ['user_registration']]
        ),
        new Get(
            security: 'object == user'
        ),
        new Patch(
            security: 'object == user',
            denormalizationContext: ['groups' => ['user_update']]
        ),
        new Delete(
            security: 'object == user'
        ),
    ],
    normalizationContext: ['groups' => ['users_read']]
)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['customers_read', 'invoices_read', 'invoices_subresource', 'users_read'])]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Groups([
        'customers_read',
        'invoices_read',
        'invoices_subresource',
        'users_read',
        'user_registration',
        'user_update',
    ])]
    #[Assert\NotBlank(message: "L'email doit être renseigné !")]
    #[Assert\Email(message: "L'adresse email doit avoir un format valide !")]
    private ?string $email = null;

    #[ORM\Column(type: 'json')]
    #[Ignore]
    private array $roles = [];

    #[ORM\Column(length: 255)]
    #[Groups(['user_registration'])]
    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire')]
    private ?string $password = null;

    #[ORM\Column(length: 255)]
    #[Groups([
        'customers_read',
        'invoices_read',
        'invoices_subresource',
        'users_read',
        'user_registration',
        'user_update',
    ])]
    #[Assert\NotBlank(message: 'Le prénom est obligatoire')]
    #[Assert\Length(
        min: 3,
        minMessage: 'Le prénom doit faire entre 3 et 255 caractères',
        max: 255,
        maxMessage: 'Le prénom doit faire entre 3 et 255 caractères'
    )]
    private ?string $firstName = null;

    #[ORM\Column(length: 255)]
    #[Groups([
        'customers_read',
        'invoices_read',
        'invoices_subresource',
        'users_read',
        'user_registration',
        'user_update',
    ])]
    #[Assert\NotBlank(message: 'Le nom de famille est obligatoire')]
    #[Assert\Length(
        min: 3,
        minMessage: 'Le nom de famille doit faire entre 3 et 255 caractères',
        max: 255,
        maxMessage: 'Le nom de famille doit faire entre 3 et 255 caractères'
    )]
    private ?string $lastName = null;

    #[ORM\OneToMany(targetEntity: Customer::class, mappedBy: 'user')]
    private Collection $customers;

    public function __construct()
    {
        $this->customers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function setRoles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void
    {
        // Clear temporary sensitive data here if necessary.
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): self
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): self
    {
        $this->lastName = $lastName;

        return $this;
    }

    /**
     * @return Collection<int, Customer>
     */
    public function getCustomers(): Collection
    {
        return $this->customers;
    }

    public function addCustomer(Customer $customer): self
    {
        if (!$this->customers->contains($customer)) {
            $this->customers->add($customer);
            $customer->setUser($this);
        }

        return $this;
    }

    public function removeCustomer(Customer $customer): self
    {
        if ($this->customers->removeElement($customer)) {
            if ($customer->getUser() === $this) {
                $customer->setUser(null);
            }
        }

        return $this;
    }
}