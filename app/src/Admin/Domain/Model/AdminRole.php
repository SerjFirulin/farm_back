<?php

declare(strict_types=1);

namespace App\Admin\Domain\Model;

enum AdminRole: string
{
    case Administrator = 'administrator';
    case Editor = 'editor';
}
