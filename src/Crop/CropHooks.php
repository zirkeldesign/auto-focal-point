<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Crop;

use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Moves the crop of hard-cropped image sizes onto the attachment's focal point.
 *
 * image_resize_dimensions does not say which attachment is being resized, so the
 * attachment is remembered from intermediate_image_sizes_advanced, which core
 * fires right before it creates the sub-sizes. The crop only applies when the
 * image being resized has exactly that attachment's dimensions, so an unrelated
 * resize later in the same request is left alone.
 */
final class CropHooks
{
    private static ?int $attachmentId = null;

    private static int $width = 0;

    private static int $height = 0;

    private static bool $computing = false;

    public static function register(): void
    {
        add_filter('intermediate_image_sizes_advanced', [self::class, 'remember'], 10, 3);
        // Last, so plugins that resize inside this filter (WP Retina 2x) still crop on the point.
        add_filter('wp_generate_attachment_metadata', [self::class, 'forget'], PHP_INT_MAX, 1);
        // After Theia Smart Thumbnails (100), so a migrated site crops with our points.
        add_filter('image_resize_dimensions', [self::class, 'dimensions'], 110, 6);
    }

    /**
     * @param  array<string, array<string, mixed>>  $sizes
     * @param  array<string, mixed>  $imageMeta
     * @return array<string, array<string, mixed>>
     */
    public static function remember(array $sizes, array $imageMeta, mixed $attachmentId = 0): array
    {
        self::$attachmentId = (int) $attachmentId ?: null;
        self::$width = (int) ($imageMeta['width'] ?? 0);
        self::$height = (int) ($imageMeta['height'] ?? 0);

        return $sizes;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function forget(array $metadata): array
    {
        self::$attachmentId = null;

        return $metadata;
    }

    /**
     * Sizes arrive untyped: core documents resize(null, 300) for height-only resizes.
     *
     * @param  array<int, int>|false|null  $output
     * @return array<int, int>|false|null
     */
    public static function dimensions(array|false|null $output, mixed $origW, mixed $origH, mixed $destW, mixed $destH, mixed $crop): array|false|null
    {
        $origW = (int) $origW;
        $origH = (int) $origH;
        $destW = (int) $destW;
        $destH = (int) $destH;

        // An explicit crop anchor such as ['left', 'top'] is a deliberate choice by the theme.
        if ($crop !== true || self::$attachmentId === null) {
            return $output;
        }

        if ($origW !== self::$width || $origH !== self::$height) {
            return $output;
        }

        if (self::$computing) {
            return $output;
        }

        $point = FocalPointStore::get(self::$attachmentId);

        if ($point === null) {
            return $output;
        }

        // Let core (and any earlier filter) size the crop, then move it.
        self::$computing = true;
        $dimensions = $output ?? image_resize_dimensions($origW, $origH, $destW, $destH, true);
        self::$computing = false;

        if (! is_array($dimensions)) {
            return $dimensions;
        }

        return CropCalculator::focus($dimensions, $origW, $origH, $point);
    }
}
