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
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: Types::BINARY, length: 16, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'issuer', length: 255)]
    private string $issuer;

    #[ORM\Column(name: 'subject', length: 255)]
    private string $subject;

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
