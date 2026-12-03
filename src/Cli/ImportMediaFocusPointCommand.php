<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

/**
 * Copies focal points set with Media Focus Point.
 */
final class ImportMediaFocusPointCommand extends ImportCommand
{
    public const META_KEY = 'bg_pos_desktop';

    /**
     * Import focal points from Media Focus Point.
     *
     * Media Focus Point's own data stays in place, so the plugin can be switched
     * back. Images that already have a focal point keep it unless --overwrite is
     * given. Crops are not regenerated; run `wp media regenerate` afterwards.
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
     *     wp auto-focal-point import-media-focus-point --dry-run
     *     wp auto-focal-point import-media-focus-point
     *
     * @param  array<int, string>  $args
     * @param  array<string, mixed>  $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $this->run($assocArgs);
    }

    /**
     * Media Focus Point stores a CSS position, "60% 20%", x first.
     */
    public static function fromMediaFocusPoint(mixed $value): ?FocalPoint
    {
        if (! is_string($value) || ! preg_match('/^\s*(-?\d+(?:\.\d+)?)%\s+(-?\d+(?:\.\d+)?)%\s*$/', $value, $match)) {
            return null;
        }

        return new FocalPoint((float) $match[1] / 100, (float) $match[2] / 100, FocalPoint::SOURCE_IMPORTED);
    }

    protected function metaKey(): string
    {
        return self::META_KEY;
    }

    protected function point(mixed $value, int $attachmentId): ?FocalPoint
    {
        return self::fromMediaFocusPoint($value);
    }

    protected function pluginName(): string
    {
        return 'Media Focus Point';
    }
}
