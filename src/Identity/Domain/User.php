<?php

declare(strict_types=1);

namespace App\Identity\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'identity_account', uniqueConstraints: [new ORM\UniqueConstraint(name: 'uq_identity_account_issuer_subject', columns: ['issuer', 'subject'])])]
final class User implements UserInterface
{
    public const string STATUS_ACTIVE = 'active';
    public const string STATUS_SUSPENDED = 'suspended';
    public const string STATUS_REVOKED = 'revoked';

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: Types::BINARY, length: 16, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'issuer', length: 255)]
    private string $issuer;

    #[ORM\Column(name: 'subject', length: 255)]
    private string $subject;

    #[ORM\Column(name: 'status', length: 16, options: ['default' => self::STATUS_ACTIVE])]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(name: 'session_version', type: Types::INTEGER, options: ['unsigned' => true, 'default' => 1])]
    private int $sessionVersion = 1;

    private ?string $providerSessionId = null;

    private ?string $sessionBinding = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE, precision: 6)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, precision: 6)]
    private DateTimeImmutable $updatedAt;

    #[ORM\Version]
    #[ORM\Column(name: 'row_version', type: Types::INTEGER, options: ['unsigned' => true])]
    private int $rowVersion = 1;

    public function __construct(string $issuer, string $subject, ?DateTimeImmutable $createdAt = null)
    {
        if ($issuer === '' || strlen($issuer) > 255) {
            throw new \InvalidArgumentException('The OIDC issuer must contain between 1 and 255 bytes.');
        }

        if ($subject === '' || strlen($subject) > 255) {
            throw new \InvalidArgumentException('The OIDC subject must contain between 1 and 255 bytes.');
        }

        $this->id = Uuid::v7()->toBinary();
        $this->issuer = $issuer;
        $this->subject = $subject;
        $this->createdAt = ($createdAt ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'));
        $this->updatedAt = $this->createdAt;
    }

    public static function fromIdentityAccount(Uuid $id, string $issuer, string $subject, string $status, int $sessionVersion): self
    {
        if (!in_array($status, [self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_REVOKED], true)) {
            throw new \InvalidArgumentException('The identity account has an unsupported status.');
        }

        if ($sessionVersion < 1) {
            throw new \InvalidArgumentException('The identity account session version must be positive.');
        }

        $user = new self($issuer, $subject);
        $user->id = $id->toBinary();
        $user->status = $status;
        $user->sessionVersion = $sessionVersion;

        return $user;
    }

    public function getId(): Uuid
    {
        return Uuid::fromBinary($this->id);
    }

    public function getIssuer(): string
    {
        return $this->issuer;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getSessionVersion(): int
    {
        return $this->sessionVersion;
    }

    public function getProviderSessionId(): ?string
    {
        return $this->providerSessionId;
    }

    public function getSessionBinding(): ?string
    {
        return $this->sessionBinding;
    }

    public function withProviderSessionId(string $providerSessionId): self
    {
        $user = clone $this;
        $user->providerSessionId = $providerSessionId;

        return $user;
    }

    public function withSessionBinding(string $sessionBinding): self
    {
        $user = clone $this;
        $user->sessionBinding = $sessionBinding;

        return $user;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->getId()->toRfc4122();
    }
}
