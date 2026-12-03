<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

/**
 * Copies focal points set with WP SmartCrop.
 */
final class ImportSmartCropCommand extends ImportCommand
{
    public const META_KEY = '_wpsmartcrop_image_focus';

    public const ENABLED_META_KEY = '_wpsmartcrop_enabled';

    /**
     * Import focal points from WP SmartCrop.
     *
     * Only images with SmartCrop switched on are imported; SmartCrop keeps the
     * point of an image it was switched off for, but does not use it. Its own
     * data stays in place, so the plugin can be switched back. Images that
     * already have a focal point keep it unless --overwrite is given. Crops are
     * not regenerated; run `wp media regenerate` afterwards.
     *
     * ## OPTIONS
     *
     * [--overwrite]
     * : Replace focal points that are already set.
     *
     * [--dry-run]
     * : Report what would be imported without writing anything.
     *
     * ## EXAMPLES
     *
     *     wp auto-focal-point import-smartcrop --dry-run
     *     wp auto-focal-point import-smartcrop
     *
     * @param  array<int, string>  $args
     * @param  array<string, mixed>  $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $this->run($assocArgs);
    }

    /**
     * SmartCrop stores ['left' => 60.0, 'top' => 20.0] in percent.
     */
    public static function fromSmartCrop(mixed $value, mixed $enabled): ?FocalPoint
    {
        if ((int) $enabled !== 1 || ! is_array($value) || ! is_numeric($value['left'] ?? null) || ! is_numeric($value['top'] ?? null)) {
            return null;
        }

        return new FocalPoint((float) $value['left'] / 100, (float) $value['top'] / 100, FocalPoint::SOURCE_IMPORTED);
    }

    protected function metaKey(): string
    {
        return self::META_KEY;
    }

    protected function point(mixed $value, int $attachmentId): ?FocalPoint
    {
        return self::fromSmartCrop($value, get_post_meta($attachmentId, self::ENABLED_META_KEY, true));
    }

    protected function pluginName(): string
    {
        return 'WP SmartCrop';
    }
}
