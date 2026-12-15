<?php

declare(strict_types=1);

namespace App\ContentCollection\Presentation\Http\Response;

use App\ContentCollection\Application\CollectionSchedule;

final readonly class ScheduleView
{
    /** @var list<string> HH:MM in the timezone */
    public array $times;

    public string $timezone;

    public function __construct()
    {
        $this->times = CollectionSchedule::TIMES;
        $this->timezone = CollectionSchedule::TIMEZONE;
    }
}
