<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

/**
 * Copies focal points set with Theia Smart Thumbnails.
 */
final class ImportTheiaCommand extends ImportCommand
{
    public const THEIA_META_KEY = 'theiaSmartThumbnails_position';

    /**
     * Import focal points from Theia Smart Thumbnails.
     *
     * Theia's own data stays in place, so the plugin can be switched back. Images
     * that already have a focal point keep it unless --overwrite is given. Crops
     * are not regenerated; run `wp media regenerate` afterwards.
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
     *     wp auto-focal-point import-theia --dry-run
     *     wp auto-focal-point import-theia
     *
     * @param  array<int, string>  $args
     * @param  array<string, mixed>  $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $this->run($assocArgs);
    }

    /**
     * Theia stores [x, y] as fractions, x first.
     */
    public static function fromTheia(mixed $value): ?FocalPoint
    {
        if (! is_array($value) || ! is_numeric($value[0] ?? null) || ! is_numeric($value[1] ?? null)) {
            return null;
        }

        return new FocalPoint((float) $value[0], (float) $value[1], FocalPoint::SOURCE_IMPORTED);
    }

    protected function metaKey(): string
    {
        return self::THEIA_META_KEY;
    }

    protected function point(mixed $value, int $attachmentId): ?FocalPoint
    {
        return self::fromTheia($value);
    }

    protected function pluginName(): string
    {
        return 'Theia Smart Thumbnails';
    }
}
