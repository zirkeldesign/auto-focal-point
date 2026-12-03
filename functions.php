<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Public API for themes and other plugins.
 */
if (! defined('ABSPATH')) {
    exit;
}

if (! function_exists('auto_focal_point_get_position')) {
    /**
     * The focal point of an attachment as fractions from the top left, or null when none is set.
     *
     * @return array{0: float, 1: float}|null
     */
    function auto_focal_point_get_position(int $attachmentId): ?array
    {
        $point = FocalPointStore::get($attachmentId);

        return $point === null ? null : [$point->x, $point->y];
    }
}
