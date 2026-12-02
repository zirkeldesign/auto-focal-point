<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Crop;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

/**
 * Moves a crop window computed by core onto a focal point.
 *
 * Core decides whether to crop and how large the window is; only the window's
 * position changes. The window is centred on the focal point, then pushed back
 * inside the image. A centred focal point gives core's own position.
 */
final class CropCalculator
{
    /**
     * @param  array<int, int>  $dimensions  The image_resize_dimensions() result: dst_x, dst_y, src_x, src_y, dst_w, dst_h, src_w, src_h.
     * @return array<int, int>
     */
    public static function focus(array $dimensions, int $origW, int $origH, FocalPoint $point): array
    {
        if (count($dimensions) < 8) {
            return $dimensions;
        }

        $dimensions[2] = self::offset($origW, (int) $dimensions[6], $point->x);
        $dimensions[3] = self::offset($origH, (int) $dimensions[7], $point->y);

        return $dimensions;
    }

    public static function offset(int $orig, int $crop, float $focus): int
    {
        $max = $orig - $crop;

        if ($max <= 0) {
            return 0;
        }

        $start = (int) floor($focus * $orig - $crop / 2);

        return max(0, min($max, $start));
    }
}
