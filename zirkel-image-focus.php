<?php

/**
 * Plugin Name:       Zirkel Image Focus
 * Plugin URI:        https://github.com/zirkeldesign/zirkel-image-focus
 * Description:       Set a focal point per image so every crop keeps the subject in frame, in generated thumbnails and in CSS object-fit images alike.
 * Version:           0.3.3
 * Author:            zirkel.design
 * Author URI:        https://zirkel.design
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zirkel-image-focus
 * Domain Path:       /languages
 * Requires PHP:      8.3
 * Requires at least: 6.6
 */

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

define('AUTO_FOCAL_POINT_VERSION', '0.3.3');
define('AUTO_FOCAL_POINT_FILE', __FILE__);
define('AUTO_FOCAL_POINT_DIR', plugin_dir_path(__FILE__));
define('AUTO_FOCAL_POINT_URL', plugin_dir_url(__FILE__));

require_once AUTO_FOCAL_POINT_DIR.'autoload.php';
require_once AUTO_FOCAL_POINT_DIR.'functions.php';

/*
 * load_plugin_textdomain() is intentionally not called: WordPress 4.6+ loads
 * `zirkel-image-focus-{locale}.mo` from /languages/ by itself.
 */
add_action('plugins_loaded', static function (): void {
    Plugin::boot();
});
