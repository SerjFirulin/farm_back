<?php

declare(strict_types=1);

namespace App\News\Application\Import;

/**
 * What "app:news:import" did with one record of the file. In a dry run it is what would be done.
 */
enum NewsImportOutcome: string
{
    case Created = 'created';

    case Updated = 'updated';

    /** The news of the key already has the data of the record, or --update was not given. */
    case Skipped = 'skipped';

    /** Another news already links to the same original (T-140): the record is never written, even with --update. */
    case DuplicateSourceUrl = 'duplicate_source_url';

    /** The key is taken by a news that links to another original; written only with --update (T-140). */
    case KeyConflict = 'key_conflict';
}
