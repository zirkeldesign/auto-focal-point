<?php

/**
 * Remove the focal points this plugin stored.
 *
 * Thumbnails that were already cropped stay as they are. Focal points imported
 * from Theia Smart Thumbnails remain in Theia's own field.
 */

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_metadata('post', 0, '_auto_focal_point', '', true);
delete_metadata('post', 0, '_auto_focal_point_rev', '', true);
delete_metadata('post', 0, '_auto_focal_point_lock', '', true);
