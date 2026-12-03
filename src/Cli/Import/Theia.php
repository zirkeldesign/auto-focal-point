<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli\Import;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

final class Theia implements Source
{
    public const META_KEY = 'theiaSmartThumbnails_position';

    public function slug(): string
    {
        return 'theia';
    }

    public function name(): string
    {
        return 'Theia Smart Thumbnails';
    }

    public function metaKey(): string
    {
        return self::META_KEY;
    }

    public function point(mixed $value, int $attachmentId): ?FocalPoint
    {
        return self::parse($value);
    }

    /**
     * Theia stores [x, y] as fractions, x first.
     */
    public static function parse(mixed $value): ?FocalPoint
    {
        if (! is_array($value) || ! is_numeric($value[0] ?? null) || ! is_numeric($value[1] ?? null)) {
            return null;
        }

        return new FocalPoint((float) $value[0], (float) $value[1], FocalPoint::SOURCE_IMPORTED);
    }
}
