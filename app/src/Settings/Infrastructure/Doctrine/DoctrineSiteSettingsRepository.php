<?php

declare(strict_types=1);

namespace App\Settings\Infrastructure\Doctrine;

use App\Settings\Domain\Model\SiteSettings;
use App\Settings\Domain\SiteSettingsRepository;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineSiteSettingsRepository implements SiteSettingsRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function get(): SiteSettings
    {
        return $this->entityManager->getRepository(SiteSettings::class)->findOneBy([], ['id' => 'ASC']) ?? new SiteSettings();
    }

    public function save(SiteSettings $settings): void
    {
        $this->writer->save($settings);
    }
}
