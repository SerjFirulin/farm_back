<?php

declare(strict_types=1);

namespace App\Media\Infrastructure\Doctrine;

use App\Media\Domain\MediaRepository;
use App\Media\Domain\Model\MediaFile;
use App\Shared\Domain\Exception\DomainConflict;
use App\Shared\Domain\Pagination\Page;
use App\Shared\Domain\Pagination\PageRequest;
use App\Shared\Infrastructure\Doctrine\EntityWriter;
use App\Shared\Infrastructure\Doctrine\QueryPaginator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineMediaRepository implements MediaRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EntityWriter $writer,
    ) {
    }

    public function save(MediaFile $file): void
    {
        $this->writer->save($file);
    }

    public function remove(MediaFile $file): void
    {
        $this->writer->remove(
            $file,
            static fn (\Throwable $exception): DomainConflict => new DomainConflict('media_in_use', 'File is used by a game, server or news item.', $exception),
        );
    }

    public function findById(int $id): ?MediaFile
    {
        return $this->entityManager->find(MediaFile::class, $id);
    }

    public function paginate(PageRequest $request): Page
    {
        return QueryPaginator::paginate(
            $this->entityManager->createQueryBuilder()->select('m')->from(MediaFile::class, 'm')->orderBy('m.id', 'DESC'),
            MediaFile::class,
            $request,
        );
    }
}
