<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli\Import;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

/**
 * Only images with SmartCrop switched on count: SmartCrop keeps the point of an
 * image it was switched off for, but does not use it.
 */
final class SmartCrop implements Source
{
    public const META_KEY = '_wpsmartcrop_image_focus';

    public const ENABLED_META_KEY = '_wpsmartcrop_enabled';

    public function slug(): string
    {
        return 'smartcrop';
    }

    public function name(): string
    {
        return 'WP SmartCrop';
    }

    public function metaKey(): string
    {
        return self::META_KEY;
    }

    public function point(mixed $value, int $attachmentId): ?FocalPoint
    {
        return self::parse($value, get_post_meta($attachmentId, self::ENABLED_META_KEY, true));
    }

    /**
     * SmartCrop stores ['left' => 60.0, 'top' => 20.0] in percent.
     */
    public static function parse(mixed $value, mixed $enabled): ?FocalPoint
    {
        if ((int) $enabled !== 1 || ! is_array($value) || ! is_numeric($value['left'] ?? null) || ! is_numeric($value['top'] ?? null)) {
            return null;
        }

        return new FocalPoint((float) $value['left'] / 100, (float) $value['top'] / 100, FocalPoint::SOURCE_IMPORTED);
    }
}
