<?php

declare(strict_types=1);

namespace App\Admin\Infrastructure\Doctrine;

use App\Admin\Domain\AdminSignInFailureLog;
use App\Admin\Domain\Model\AdminSignInFailure;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineAdminSignInFailureLog implements AdminSignInFailureLog
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Inserted directly, so recording never flushes other pending changes of the request.
     */
    public function record(AdminSignInFailure $failure): void
    {
        $this->entityManager->getConnection()->insert(
            'admin_sign_in_failures',
            [
                'reason' => $failure->reason()->value,
                'admin_id' => $failure->adminId(),
                'email' => $failure->email(),
                'client_ip' => $failure->clientIp(),
                'endpoint' => $failure->endpoint()->value,
                'occurred_at' => $failure->occurredAt(),
                'trusted_device' => $failure->trustedDevice(),
            ],
            ['admin_id' => Types::INTEGER, 'occurred_at' => Types::DATETIME_IMMUTABLE, 'trusted_device' => Types::BOOLEAN],
        );
    }

    public function removeOccurredBefore(\DateTimeImmutable $threshold): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM admin_sign_in_failures WHERE occurred_at < ?',
            [$threshold],
            [Types::DATETIME_IMMUTABLE],
        );
    }
}
