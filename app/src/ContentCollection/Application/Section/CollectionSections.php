<?php

declare(strict_types=1);

namespace App\ContentCollection\Application\Section;

use App\ContentCollection\Domain\Model\CollectionSwitch;
use App\Shared\Application\Exception\NotFound;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * All registered sections in the order of execution.
 */
final readonly class CollectionSections
{
    private const string CODE_PATTERN = '/^[a-z0-9_]{1,32}$/D';

    /** @var list<CollectionSection> */
    private array $sections;

    /**
     * @param iterable<CollectionSection> $sections
     */
    public function __construct(
        #[AutowireIterator(CollectionSection::TAG)]
        iterable $sections,
    ) {
        $list = [];

        foreach ($sections as $section) {
            $code = $section->code();

            if (1 !== preg_match(self::CODE_PATTERN, $code) || CollectionSwitch::COLLECTION === $code) {
                throw new \LogicException(\sprintf('Invalid content collection section code "%s".', $code));
            }

            if (\array_key_exists($code, $list)) {
                throw new \LogicException(\sprintf('Content collection section "%s" is registered twice.', $code));
            }

            $list[$code] = $section;
        }

        uasort($list, static fn (CollectionSection $a, CollectionSection $b): int => [$a->position(), $a->code()] <=> [$b->position(), $b->code()]);
        $this->sections = array_values($list);
    }

    /**
     * @return list<CollectionSection>
     */
    public function all(): array
    {
        return $this->sections;
    }

    /**
     * @throws NotFound
     */
    public function get(string $code): CollectionSection
    {
        foreach ($this->sections as $section) {
            if ($section->code() === $code) {
                return $section;
            }
        }

        throw new NotFound('Content collection section', $code);
    }
}
