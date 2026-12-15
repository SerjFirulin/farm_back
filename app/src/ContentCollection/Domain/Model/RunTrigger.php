<?php

declare(strict_types=1);

namespace App\ContentCollection\Domain\Model;

enum RunTrigger: string
{
    /** The product schedule (scheduler container). */
    case Schedule = 'schedule';

    /** The console command app:content:collect. */
    case Manual = 'manual';
}
