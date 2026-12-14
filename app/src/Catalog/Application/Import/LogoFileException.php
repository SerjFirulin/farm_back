<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import;

/**
 * A logo named in a data file is missing, is not an allowed image or has wrong dimensions.
 */
final class LogoFileException extends \RuntimeException
{
}
