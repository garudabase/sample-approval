<?php

declare(strict_types=1);

namespace App\Module\Auth\Entity;

use App\Module\AccessControl\Entity\Role;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const string STATUS_ACTIVE = 'active';
    public const string STATUS_SUSPENDED = 'suspended';
    public const string STATUS_LOCKED = 'locked';
    public const string STATUS_UNVERIFIED = 'unverified';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $fullName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatarPath = null;

    #[ORM\Column(length: 255)]
    private string $passwordHash = '';

    #[ORM\Column(length: 32)]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column]
    private bool $mfaEnabled = false;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $mfaSecret = null;

    #[ORM\Column]
    private int $failedLoginAttempts = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lockedUntil = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $emailVerificationTokenHash = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $passwordResetTokenHash = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $passwordResetExpiresAt = null;

    /** @var Collection<int, Role> */
    #[ORM\ManyToMany(targetEntity: Role::class)]
    #[ORM\JoinTable(name: 'user_roles')]
    private Collection $userRoles;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $email)
    {
        $this->id = Uuid::v7();
        $this->email = strtolower(trim($email));
        $this->userRoles = new ArrayCollection();
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getFullName(): ?string
    {
        return $this->fullName;
    }

    public function setFullName(?string $fullName): void
    {
        $trimmed = null !== $fullName ? trim($fullName) : null;
        $this->fullName = '' === $trimmed ? null : $trimmed;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getAvatarPath(): ?string
    {
        return $this->avatarPath;
    }

    public function setAvatarPath(?string $avatarPath): void
    {
        $this->avatarPath = $avatarPath;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getUserIdentifier(): string
    {
        return '' !== $this->email ? $this->email : $this->id->toRfc4122();
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isMfaEnabled(): bool
    {
        return $this->mfaEnabled;
    }

    public function enableMfa(string $secret): void
    {
        $this->mfaSecret = $secret;
        $this->mfaEnabled = true;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function disableMfa(): void
    {
        $this->mfaSecret = null;
        $this->mfaEnabled = false;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getMfaSecret(): ?string
    {
        return $this->mfaSecret;
    }

    public function getFailedLoginAttempts(): int
    {
        return $this->failedLoginAttempts;
    }

    public function incrementFailedLoginAttempts(): void
    {
        ++$this->failedLoginAttempts;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function resetFailedLoginAttempts(): void
    {
        $this->failedLoginAttempts = 0;
        $this->lockedUntil = null;
        if (self::STATUS_LOCKED === $this->status) {
            $this->status = self::STATUS_ACTIVE;
        }
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function lockUntil(\DateTimeImmutable $until): void
    {
        $this->lockedUntil = $until;
        $this->status = self::STATUS_LOCKED;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isCurrentlyLocked(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        if (self::STATUS_SUSPENDED === $this->status) {
            return true;
        }

        return null !== $this->lockedUntil && $this->lockedUntil > $now;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = ['ROLE_USER'];
        foreach ($this->userRoles as $role) {
            $roles[] = $role->getName();
        }

        return array_values(array_unique($roles));
    }

    /**
     * @return Collection<int, Role>
     */
    public function getUserRoles(): Collection
    {
        return $this->userRoles;
    }

    public function addRole(Role $role): void
    {
        if (!$this->userRoles->contains($role)) {
            $this->userRoles->add($role);
            $this->updatedAt = new \DateTimeImmutable();
        }
    }

    public function removeRole(Role $role): void
    {
        if ($this->userRoles->removeElement($role)) {
            $this->updatedAt = new \DateTimeImmutable();
        }
    }

    /**
     * @return list<string>
     */
    public function getPermissionCodes(): array
    {
        $codes = [];
        foreach ($this->userRoles as $role) {
            foreach ($role->getPermissions() as $permission) {
                $codes[] = $permission->getCode();
            }
        }

        return array_values(array_unique($codes));
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isEmailVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function setEmailVerificationTokenHash(?string $hash): void
    {
        $this->emailVerificationTokenHash = $hash;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function markEmailVerified(): void
    {
        $this->emailVerifiedAt = new \DateTimeImmutable();
        $this->emailVerificationTokenHash = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function setPasswordResetToken(string $hash, \DateTimeImmutable $expiresAt): void
    {
        $this->passwordResetTokenHash = $hash;
        $this->passwordResetExpiresAt = $expiresAt;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function clearPasswordResetToken(): void
    {
        $this->passwordResetTokenHash = null;
        $this->passwordResetExpiresAt = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isPasswordResetTokenExpired(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return null === $this->passwordResetExpiresAt || $this->passwordResetExpiresAt <= $now;
    }

    public function anonymize(string $randomPasswordHash): void
    {
        $this->email = sprintf('anonymized-%s@deleted.local', $this->id->toRfc4122());
        $this->fullName = null;
        $this->passwordHash = $randomPasswordHash;
        $this->status = self::STATUS_SUSPENDED;
        $this->mfaEnabled = false;
        $this->mfaSecret = null;
        $this->emailVerificationTokenHash = null;
        $this->passwordResetTokenHash = null;
        $this->passwordResetExpiresAt = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function eraseCredentials(): void
    {
    }
}
