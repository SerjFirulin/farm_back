<?php

declare(strict_types=1);

namespace App\Catalog\Application\Import;

/**
 * Checks a logo named in a data file: a plain file name (no directories) in the given directory, a square PNG, JPEG or
 * WebP image of 128-1024 px and up to 5 MB, with the extension of its real type.
 */
final readonly class LogoFileReader
{
    private const string NAME_PATTERN = '/^[a-z0-9][a-z0-9-]*\.(png|jpg|jpeg|webp)$/D';
    private const array TYPES = [
        \IMAGETYPE_PNG => ['image/png', ['png']],
        \IMAGETYPE_JPEG => ['image/jpeg', ['jpg', 'jpeg']],
        \IMAGETYPE_WEBP => ['image/webp', ['webp']],
    ];
    private const int MAX_BYTES = 5 * 1024 * 1024;
    private const int MIN_SIDE = 128;
    private const int MAX_SIDE = 1024;

    /**
     * @param string $owner   who the logo belongs to, for the messages: 'the game "cs2"'
     * @param string $example a valid file name for the message about a wrong name
     *
     * @throws LogoFileException
     */
    public function read(string $directory, mixed $name, string $owner, string $example): LogoSpec
    {
        if (!\is_string($name) || 1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new LogoFileException(\sprintf('Logo of %s must be a file name like "%s" (png, jpg, jpeg or webp), without directories.', $owner, $example));
        }

        $path = $directory.'/'.$name;
        if (!is_file($path)) {
            throw new LogoFileException(\sprintf('Logo file "%s" of %s does not exist.', $path, $owner));
        }

        $size = filesize($path);
        $image = @getimagesize($path);
        if (false === $size || false === $image || !\array_key_exists($image[2], self::TYPES)) {
            throw new LogoFileException(\sprintf('Logo "%s" of %s is not a PNG, JPEG or WebP image.', $name, $owner));
        }

        [$mimeType, $extensions] = self::TYPES[$image[2]];
        if (!\in_array(pathinfo($name, \PATHINFO_EXTENSION), $extensions, true)) {
            throw new LogoFileException(\sprintf('Logo "%s" of %s: the extension does not match the image type %s.', $name, $owner, $mimeType));
        }

        [$width, $height] = $image;
        if ($size > self::MAX_BYTES || $width !== $height || $width < self::MIN_SIDE || $width > self::MAX_SIDE) {
            throw new LogoFileException(\sprintf('Logo "%s" of %s must be a square of %d-%d px and up to 5 MB; it is %dx%d px, %d bytes.', $name, $owner, self::MIN_SIDE, self::MAX_SIDE, $width, $height, $size));
        }

        return new LogoSpec($path, $mimeType, $size, $width, $height);
    }
}
