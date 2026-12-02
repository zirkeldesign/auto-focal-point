<?php

/**
 * Assertions for bin/integration-check.sh, run with `wp eval-file`.
 * No strict_types declaration: wp eval-file evals the file, where it may not come first.
 */

use ZirkelDesign\AutoFocalPoint\Admin\FocalPointField;
use ZirkelDesign\AutoFocalPoint\Cli\ImportTheiaCommand;
use ZirkelDesign\AutoFocalPoint\Crop\CacheBust;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

require_once ABSPATH.'wp-admin/includes/file.php';
require_once ABSPATH.'wp-admin/includes/media.php';
require_once ABSPATH.'wp-admin/includes/image.php';

$failures = 0;

$check = static function (string $what, bool $ok) use (&$failures): void {
    echo ($ok ? '  ✓ ' : '  ✗ ').$what.PHP_EOL;
    $failures += $ok ? 0 : 1;
};

// Every notice, warning or deprecation raised from the plugin's own files fails the run.
$pluginErrors = [];
set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$pluginErrors): bool {
    if (str_contains($file, '/auto-focal-point/')) {
        $pluginErrors[] = "{$message} in {$file}:{$line}";
    }

    return false;
});

/** 1200x800 JPEG, left half red, right half blue. */
$upload = static function (string $name): int {
    $image = imagecreatetruecolor(1200, 800);
    imagefilledrectangle($image, 0, 0, 599, 799, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 600, 0, 1199, 799, imagecolorallocate($image, 0, 0, 255));
    $path = sys_get_temp_dir().'/'.$name;
    imagejpeg($image, $path, 95);
    $id = media_handle_sideload(['name' => $name, 'tmp_name' => $path], 0);

    return is_wp_error($id) ? 0 : (int) $id;
};

/** Which half the 150x150 thumbnail shows, read from its centre pixel. */
$thumbnailSide = static function (int $id): string {
    $size = image_get_intermediate_size($id, 'thumbnail');
    $path = path_join(dirname((string) get_attached_file($id)), (string) ($size['file'] ?? ''));
    $image = @imagecreatefromjpeg($path);

    if ($image === false) {
        return 'missing';
    }

    $rgb = imagecolorat($image, 75, 75);

    return (($rgb >> 16) & 0xFF) > (($rgb) & 0xFF) ? 'red' : 'blue';
};

$thumbnailPath = static function (int $id): string {
    $size = image_get_intermediate_size($id, 'thumbnail');

    return path_join(dirname((string) get_attached_file($id)), (string) ($size['file'] ?? ''));
};

$rest = static function (int $id, array $meta): WP_REST_Response {
    $request = new WP_REST_Request('POST', "/wp/v2/media/{$id}");
    $request->set_body_params(['meta' => [FocalPointStore::META_KEY => $meta]]);

    return rest_ensure_response(rest_do_request($request));
};

echo 'Crop on upload and recrop from the media field'.PHP_EOL;
$id = $upload('split.jpg');
$check('upload without a point crops from the centre (centre pixel is the seam, either side)', in_array($thumbnailSide($id), ['red', 'blue'], true));

$fields = apply_filters('attachment_fields_to_edit', [], get_post($id));
$check('media modal shows the focal point field', isset($fields['afp_focal_point']) && str_contains((string) $fields['afp_focal_point']['html'], 'afp-picker'));
$check('compat markup renders without errors', str_contains(get_compat_media_markup($id)['item'] ?? '', 'afp-picker'));

touch($thumbnailPath($id).'.webp');
FocalPointField::save(['ID' => $id], ['afp_x' => '5', 'afp_y' => '50']);
$check('point at the left edge: thumbnail shows red', $thumbnailSide($id) === 'red');
$check('stale .webp sibling of the thumbnail is deleted', ! file_exists($thumbnailPath($id).'.webp'));
$check('revision is 1 after the first recrop', CacheBust::revision($id) === 1);

FocalPointField::save(['ID' => $id], ['afp_x' => '5', 'afp_y' => '50']);
$check('saving the same point again does not recrop', CacheBust::revision($id) === 1);

echo 'Cache-busting in the output'.PHP_EOL;
$html = wp_get_attachment_image($id, 'medium');
$check('wp_get_attachment_image: src and srcset carry ?afp=1', (bool) preg_match('/src="[^"]+\?afp=1"/', $html) && ! preg_match('/srcset="[^"]*\.jpg(?!\?afp=1) /', $html));
$check('wp_get_attachment_image: object-position 5% 50%', str_contains($html, 'object-position: 5% 50%'));

$thumbUrl = (string) wp_get_attachment_image_url($id, 'thumbnail');
$plainThumb = remove_query_arg(CacheBust::QUERY_ARG, $thumbUrl);
$content = wp_filter_content_tags("<img src=\"{$plainThumb}\" width=\"150\" height=\"150\" class=\"wp-image-{$id}\" alt=\"\">");
$check('post content: saved src gets ?afp=1 and object-position', str_contains($content, '?afp=1"') && str_contains($content, 'object-position: 5% 50%'));
$check('original file URL is not versioned', ! str_contains((string) wp_get_attachment_url($id), 'afp='));

echo 'REST API'.PHP_EOL;
$response = $rest($id, ['x' => 0.95, 'y' => 0.5]);
$check('admin moves the point via REST: 200, thumbnail shows blue, revision 2', $response->get_status() === 200 && $thumbnailSide($id) === 'blue' && CacheBust::revision($id) === 2);
$check('REST response exposes the point', ($response->get_data()['meta'][FocalPointStore::META_KEY]['x'] ?? null) == 0.95);
$check('a REST update with the same point does not recrop', $rest($id, ['x' => 0.95, 'y' => 0.5])->get_status() === 200 && CacheBust::revision($id) === 2);
$altOnly = new WP_REST_Request('POST', "/wp/v2/media/{$id}");
$altOnly->set_body_params(['alt_text' => 'Split']);
$check('a REST update without the meta key does not recrop', rest_do_request($altOnly)->get_status() === 200 && CacheBust::revision($id) === 2);

$check('out-of-range value is rejected with 400', $rest($id, ['x' => 5, 'y' => 0.5])->get_status() === 400 && CacheBust::revision($id) === 2);
$check('unknown property is rejected with 400', $rest($id, ['x' => 0.5, 'y' => 0.5, 'evil' => '<script>'])->get_status() === 400);

$author = wp_insert_user(['user_login' => 'author', 'user_pass' => wp_generate_password(), 'role' => 'author']);
$admin = get_current_user_id();
wp_set_current_user($author);
$check('an author cannot move the point on an admin\'s image (403)', $rest($id, ['x' => 0.1, 'y' => 0.1])->get_status() === 403 && CacheBust::revision($id) === 2);
$fieldsBefore = FocalPointStore::get($id);
FocalPointField::save(['ID' => $id], ['afp_x' => '10', 'afp_y' => '10']);
$check('an author cannot move it through the media field either', FocalPoint::samePosition($fieldsBefore, FocalPointStore::get($id)));
wp_set_current_user(0);
$check('anonymous REST write is refused (401)', $rest($id, ['x' => 0.1, 'y' => 0.1])->get_status() === 401);
wp_set_current_user($admin);

echo 'Theia import'.PHP_EOL;
$theia = $upload('theia.jpg');
update_post_meta($theia, ImportTheiaCommand::THEIA_META_KEY, [0.95, 0.5]);
ob_start();
(new ImportTheiaCommand)([], []);
ob_end_clean();
$imported = FocalPointStore::get($theia);
$check('Theia position is imported as source "imported"', $imported !== null && $imported->x === 0.95 && $imported->source === FocalPoint::SOURCE_IMPORTED);
$check('import does not recrop (revision stays 0)', CacheBust::revision($theia) === 0);

$evil = $upload('evil.jpg');
$GLOBALS['wpdb']->insert($GLOBALS['wpdb']->postmeta, ['post_id' => $evil, 'meta_key' => ImportTheiaCommand::THEIA_META_KEY, 'meta_value' => 'O:8:"stdClass":1:{s:1:"x";d:0.5;}']);
ob_start();
(new ImportTheiaCommand)([], []);
ob_end_clean();
$check('a serialized object in Theia\'s field is refused, not instantiated', FocalPointStore::get($evil) === null);

echo 'Robustness'.PHP_EOL;
$fatal = null;
try {
    wp_get_attachment_image_src('');
    wp_get_attachment_image_src(null);
    wp_get_attachment_image('', 'thumbnail');
    $editor = wp_get_image_editor((string) get_attached_file($id));
    $resized = is_wp_error($editor) ? $editor : $editor->resize(null, 100, true);
    wp_calculate_image_srcset([300, 200], '', [], '');
} catch (Throwable $e) {
    $fatal = $e->getMessage();
}
$check('loose values through core (empty id, height-only resize) raise no fatal'.($fatal ? ": {$fatal}" : ''), $fatal === null);

add_post_meta($id, '_auto_focal_point_lock', time(), true);
$revisionBefore = CacheBust::revision($id);
FocalPointField::save(['ID' => $id], ['afp_x' => '20', 'afp_y' => '20']);
$check('a save during a running recrop is deferred to one cron event', CacheBust::revision($id) === $revisionBefore && wp_next_scheduled('auto_focal_point_recrop', [$id]) !== false);
delete_post_meta($id, '_auto_focal_point_lock');
do_action('auto_focal_point_recrop', $id);
$check('the deferred event recrops with the latest point', CacheBust::revision($id) === $revisionBefore + 1);

$label = apply_filters('attachment_fields_to_edit', [], get_post($id))['afp_focal_point']['label'] ?? '';
$check('field label is escaped', $label === esc_html($label));

echo 'Plugin errors'.PHP_EOL;
restore_error_handler();
$check('no notice, warning or deprecation from the plugin', $pluginErrors === []);
foreach ($pluginErrors as $error) {
    echo "      {$error}".PHP_EOL;
}

echo PHP_EOL.($failures === 0 ? '✅ All checks passed' : "❌ {$failures} check(s) failed").PHP_EOL;
exit($failures === 0 ? 0 : 1);
