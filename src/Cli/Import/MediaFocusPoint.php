<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli\Import;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

final class MediaFocusPoint implements Source
{
    public const META_KEY = 'bg_pos_desktop';

    public function slug(): string
    {
        return 'media-focus-point';
    }

    public function name(): string
    {
        return 'Media Focus Point';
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
     * Media Focus Point stores a CSS position, "60% 20%", x first.
     */
    public static function parse(mixed $value): ?FocalPoint
    {
        if (! is_string($value) || ! preg_match('/^\s*(-?\d+(?:\.\d+)?)%\s+(-?\d+(?:\.\d+)?)%\s*$/', $value, $match)) {
            return null;
        }

        return new FocalPoint((float) $match[1] / 100, (float) $match[2] / 100, FocalPoint::SOURCE_IMPORTED);
    }
}
