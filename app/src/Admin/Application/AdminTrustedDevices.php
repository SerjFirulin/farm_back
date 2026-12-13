<?php

declare(strict_types=1);

namespace App\Admin\Application;

use App\Admin\Domain\Model\Admin;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Trusted device tokens (T-079): a browser that signed in to an account is not delayed by the failures of others.
 *
 * Format: "v1.<admin id>.<device id>.<expires at, unix time>.<generation>.<signature>", signed with an HMAC-SHA256
 * key derived from the application secret. There is no personal data in it; the generation of the account
 * revokes all its devices when it grows (a new password). The token gives no access by itself.
 */
final readonly class AdminTrustedDevices
{
    public const int LIFETIME_SECONDS = 30 * 24 * 3600;

    private const string VERSION = 'v1';

    private const string FORMAT = '/^v1\.([1-9][0-9]{0,18})\.([A-Za-z0-9_-]{22})\.([0-9]{1,12})\.([0-9]{1,10})\.([A-Za-z0-9_-]{43})$/D';

    private string $key;

    public function __construct(
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        string $secret,
    ) {
        if ('' === $secret) {
            throw new \LogicException('Trusted devices need APP_SECRET.');
        }

        $this->key = hash_hmac('sha256', 'admin-trusted-device', $secret, true);
    }

    /**
     * @param string|null $deviceId the device keeps its id when it signs in again; null starts a new device
     */
    public function issue(Admin $admin, ?string $deviceId): IssuedTrustedDevice
    {
        $deviceId ??= self::base64Url(random_bytes(16));
        $expiresAt = $this->clock->now()->add(new \DateInterval('PT'.self::LIFETIME_SECONDS.'S'));
        $payload = implode('.', [self::VERSION, $admin->id(), $deviceId, $expiresAt->getTimestamp(), $admin->trustedDeviceGeneration()]);

        return new IssuedTrustedDevice($payload.'.'.$this->sign($payload), $expiresAt);
    }

    /**
     * Any invalid token (malformed, altered, expired, another or unknown account, revoked) is the same as no token.
     *
     * @return string|null the device id when the token is valid for this account
     */
    public function deviceOf(#[\SensitiveParameter] ?string $token, ?Admin $admin): ?string
    {
        if (null === $token || null === $admin || 1 !== preg_match(self::FORMAT, $token, $parts)) {
            return null;
        }

        [, $adminId, $deviceId, $expiresAt, $generation, $signature] = $parts;
        $payload = substr($token, 0, -\strlen($signature) - 1);

        if (!hash_equals($this->sign($payload), $signature)
            || (string) $admin->id() !== $adminId
            || (string) $admin->trustedDeviceGeneration() !== $generation
            || (int) $expiresAt <= $this->clock->now()->getTimestamp()) {
            return null;
        }

        return $deviceId;
    }

    private function sign(string $payload): string
    {
        return self::base64Url(hash_hmac('sha256', $payload, $this->key, true));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
