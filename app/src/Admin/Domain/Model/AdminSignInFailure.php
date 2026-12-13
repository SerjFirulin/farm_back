<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

/**
 * A failed or rejected sign-in to the administration panel. Passwords, tokens and cookies are never stored.
 */
class AdminSignInFailure
{
    private ?int $id = null;

    /**
     * @param int|null    $adminId       id of the account at the time of the attempt, null for an unknown email; kept after the account is deleted
     * @param string|null $email         normalized entered email, null when the input does not look like an email (it may be a password)
     * @param bool        $trustedDevice the attempt came with a valid trusted device cookie of this account
     */
    public function __construct(
        private AdminSignInFailureReason $reason,
        private ?int $adminId,
        private ?string $email,
        private string $clientIp,
        private AdminSignInEndpoint $endpoint,
        private \DateTimeImmutable $occurredAt,
        private bool $trustedDevice = false,
    ) {
    }

    public function trustedDevice(): bool
    {
        return $this->trustedDevice;
    }

    public function id(): int
    {
        if (null === $this->id) {
            throw new \LogicException('Sign-in failure is not persisted yet.');
        }

        return $this->id;
    }

    public function reason(): AdminSignInFailureReason
    {
        return $this->reason;
    }

    public function adminId(): ?int
    {
        return $this->adminId;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function clientIp(): string
    {
        return $this->clientIp;
    }

    public function endpoint(): AdminSignInEndpoint
    {
        return $this->endpoint;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
