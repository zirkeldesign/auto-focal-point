<?php

/**
 * Assertions for bin/integration-check.sh, run with `wp eval-file`.
 * No strict_types declaration: wp eval-file evals the file, where it may not come first.
 */

use Elementor\Core\Files\CSS\Post;
use Elementor\Plugin;
use ZirkelDesign\AutoFocalPoint\Admin\FocalPointField;
use ZirkelDesign\AutoFocalPoint\Cli\ImportMediaFocusPointCommand;
use ZirkelDesign\AutoFocalPoint\Cli\ImportSmartCropCommand;
use ZirkelDesign\AutoFocalPoint\Cli\ImportTheiaCommand;
use ZirkelDesign\AutoFocalPoint\Crop\CacheBust;
use ZirkelDesign\AutoFocalPoint\Editor\Elementor;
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

if (class_exists('Meow_WR2X_Core')) {
    echo 'WP Retina 2x'.PHP_EOL;
    $retinaId = $upload('retina.jpg');
    $retinaSide = static function () use ($thumbnailPath, $retinaId): string {
        $path = (string) preg_replace('/(\.[^.]+)$/', '@2x$1', $thumbnailPath($retinaId));
        $image = is_file($path) ? @imagecreatefromjpeg($path) : false;

        if ($image === false) {
            return 'missing';
        }

        $rgb = imagecolorat($image, 150, 150);

        return (($rgb >> 16) & 0xFF) > ($rgb & 0xFF) ? 'red' : 'blue';
    };
    $check('upload writes a @2x thumbnail', $retinaSide() !== 'missing');
    FocalPointField::save(['ID' => $retinaId], ['afp_x' => '5', 'afp_y' => '50']);
    $check('point at the left edge: @2x thumbnail shows red', $retinaSide() === 'red');
    FocalPointField::save(['ID' => $retinaId], ['afp_x' => '95', 'afp_y' => '50']);
    $check('point moved to the right edge: @2x thumbnail is recropped to blue', $retinaSide() === 'blue');
    FocalPointField::save(['ID' => $retinaId], ['afp_x' => '5', 'afp_y' => '50']);
    $check('point moved back: @2x thumbnail is recropped to red again', $retinaSide() === 'red');
}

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

echo 'Media Focus Point and WP SmartCrop import'.PHP_EOL;
$mfp = $upload('mfp.jpg');
update_post_meta($mfp, ImportMediaFocusPointCommand::META_KEY, '30% 70%');
$smartOn = $upload('smartcrop-on.jpg');
update_post_meta($smartOn, ImportSmartCropCommand::META_KEY, ['left' => '25.00', 'top' => '40.00']);
update_post_meta($smartOn, ImportSmartCropCommand::ENABLED_META_KEY, 1);
$smartOff = $upload('smartcrop-off.jpg');
update_post_meta($smartOff, ImportSmartCropCommand::META_KEY, ['left' => '25.00', 'top' => '40.00']);
update_post_meta($smartOff, ImportSmartCropCommand::ENABLED_META_KEY, 0);
ob_start();
(new ImportMediaFocusPointCommand)([], []);
(new ImportSmartCropCommand)([], []);
ob_end_clean();
$point = FocalPointStore::get($mfp);
$check('Media Focus Point "30% 70%" becomes 0.3 / 0.7', $point !== null && abs($point->x - 0.3) < 1e-9 && abs($point->y - 0.7) < 1e-9);
$point = FocalPointStore::get($smartOn);
$check('WP SmartCrop point is imported where SmartCrop is on', $point !== null && abs($point->x - 0.25) < 1e-9 && abs($point->y - 0.4) < 1e-9);
$check('and skipped where it is off', FocalPointStore::get($smartOff) === null);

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

echo 'Core blocks'.PHP_EOL;
$editorImage = $upload('editor.jpg');
FocalPointStore::set($editorImage, new FocalPoint(0.6, 0.2));
$editorUrl = (string) wp_get_attachment_url($editorImage);
$mediaText = static fn (string $attrs): string => do_blocks("<!-- wp:media-text {\"mediaId\":{$editorImage},\"mediaType\":\"image\",\"imageFill\":true{$attrs}} --><div class=\"wp-block-media-text is-image-fill-element\"><figure class=\"wp-block-media-text__media\"><img src=\"{$editorUrl}\" alt=\"\" class=\"wp-image-{$editorImage} size-full\" style=\"object-position:50% 50%\"/></figure><div class=\"wp-block-media-text__content\"></div></div><!-- /wp:media-text -->");
$check('Media & Text "crop to fill" takes the point instead of 50% 50%', str_contains($mediaText(''), 'object-position:60% 20%') && ! str_contains($mediaText(''), '50% 50%'));
$check('Media & Text with its own focal point keeps it', str_contains($mediaText(',"focalPoint":{"x":0.1,"y":0.1}'), 'object-position:50% 50%'));
$parallax = do_blocks("<!-- wp:cover {\"url\":\"{$editorUrl}\",\"id\":{$editorImage},\"hasParallax\":true,\"dimRatio\":50} --><div class=\"wp-block-cover has-parallax\"><div class=\"wp-block-cover__image-background wp-image-{$editorImage} has-parallax\" style=\"background-position:50% 50%;background-image:url({$editorUrl})\"></div><span aria-hidden=\"true\" class=\"wp-block-cover__background has-background-dim\"></span><div class=\"wp-block-cover__inner-container\"></div></div><!-- /wp:cover -->");
$check('Cover with a fixed background gets background-position from the point', str_contains($parallax, 'background-position:60% 20%') && str_contains($parallax, "background-image:url({$editorUrl})"));
$cover = wp_filter_content_tags(do_blocks("<!-- wp:cover {\"url\":\"{$editorUrl}\",\"id\":{$editorImage},\"dimRatio\":50} --><div class=\"wp-block-cover\"><img class=\"wp-block-cover__image-background wp-image-{$editorImage}\" alt=\"\" src=\"{$editorUrl}\" data-object-fit=\"cover\"/><div class=\"wp-block-cover__inner-container\"></div></div><!-- /wp:cover -->"));
$check('Cover with an image background gets object-position', str_contains($cover, 'object-position: 60% 20%'));
$group = do_blocks("<!-- wp:group {\"style\":{\"background\":{\"backgroundImage\":{\"url\":\"{$editorUrl}\",\"id\":{$editorImage},\"source\":\"file\"}}}} --><div class=\"wp-block-group\"></div><!-- /wp:group -->");
$check('Group background image gets background-position', str_contains($group, 'background-position:60% 20%'));
$groupChosen = do_blocks("<!-- wp:group {\"style\":{\"background\":{\"backgroundImage\":{\"url\":\"{$editorUrl}\",\"id\":{$editorImage},\"source\":\"file\"},\"backgroundPosition\":\"10% 90%\"}}} --><div class=\"wp-block-group\"></div><!-- /wp:group -->");
$check('Group background with a chosen position keeps it', str_contains($groupChosen, 'background-position:10% 90%') && ! str_contains($groupChosen, '60% 20%'));

if (class_exists('\Elementor\Plugin')) {
    echo 'Elementor '.ELEMENTOR_VERSION.PHP_EOL;
    $imageSetting = ['id' => $editorImage, 'url' => $editorUrl];
    $data = [
        ['id' => 'c1', 'elType' => 'container', 'settings' => ['background_background' => 'classic', 'background_image' => $imageSetting], 'elements' => [
            ['id' => 'w1', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => ['image' => $imageSetting, 'height' => ['unit' => 'px', 'size' => 200], 'object-fit' => 'cover'], 'elements' => []],
            ['id' => 'w2', 'elType' => 'widget', 'widgetType' => 'image', 'settings' => ['image' => $imageSetting, 'height' => ['unit' => 'px', 'size' => 200], 'object-fit' => 'cover', 'object-position' => 'top left'], 'elements' => []],
        ]],
        ['id' => 'c2', 'elType' => 'container', 'settings' => ['background_background' => 'classic', 'background_image' => $imageSetting, 'background_position' => 'bottom right'], 'elements' => []],
    ];
    $page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Elementor']);
    update_post_meta($page, '_elementor_edit_mode', 'builder');
    update_post_meta($page, '_elementor_version', ELEMENTOR_VERSION);
    update_post_meta($page, '_elementor_data', wp_slash(wp_json_encode($data)));

    $css = Post::create($page);
    $css->update();
    $content = (string) $css->get_content();
    $check('container with "Position: Default" gets background-position 60% 20%', (bool) preg_match('/\.elementor-element-c1[^{]*\{[^}]*background-position:\s*60%\s+20%/', $content));
    $check('container with a chosen position keeps it', str_contains($content, 'bottom right') && ! preg_match('/\.elementor-element-c2[^{]*\{[^}]*60%\s+20%/', $content));
    $check('the saved Elementor data is not changed', ! str_contains((string) get_post_meta($page, '_elementor_data', true), 'initial'));

    $html = Plugin::$instance->frontend->get_builder_content($page);
    $html = wp_filter_content_tags($html);
    $w1 = preg_match('/elementor-element-w1.*?<img[^>]*>/s', $html, $m1) ? $m1[0] : '';
    $w2 = preg_match('/elementor-element-w2.*?<img[^>]*>/s', $html, $m2) ? $m2[0] : '';
    $check('Image widget without its own Object Position gets the point', str_contains($w1, 'object-position: 60% 20%'));
    $check('Image widget with "Top Left" keeps Elementor\'s position, also after the content filter', $w2 !== '' && ! str_contains($w2, 'object-position') && str_contains($w2, 'data-afp-skip'));

    $meta = get_post_meta($page, '_elementor_css', true);
    remove_action('shutdown', [Elementor::class, 'clearCache']);
    FocalPointStore::set($editorImage, new FocalPoint(0.3, 0.7));
    $scheduled = has_action('shutdown', [Elementor::class, 'clearCache']) !== false;
    Elementor::clearCache();
    $check('moving a point clears Elementor\'s CSS cache at the end of the request', $meta !== '' && $scheduled && get_post_meta($page, '_elementor_css', true) !== $meta);
} else {
    echo 'Elementor not installed, skipped'.PHP_EOL;
}

$stored = FocalPointStore::get($id);
$check('auto_focal_point_get_position() returns the stored point', $stored !== null && auto_focal_point_get_position($id) === [$stored->x, $stored->y]);

echo 'Regeneration by others'.PHP_EOL;
$plainId = $upload('plain.jpg');
$pointedId = $upload('pointed.jpg');
FocalPointStore::set($pointedId, new FocalPoint(0.1, 0.5));
$check('a new upload gets no revision', CacheBust::revision($plainId) === 0 && CacheBust::revision($pointedId) === 0);
wp_generate_attachment_metadata($pointedId, wp_get_original_image_path($pointedId));
$check('regenerating an image with a point bumps the revision once', CacheBust::revision($pointedId) === 1);
wp_generate_attachment_metadata($plainId, wp_get_original_image_path($plainId));
$check('regenerating an image without a point does not', CacheBust::revision($plainId) === 0);

echo 'Plugin errors'.PHP_EOL;
restore_error_handler();
$check('no notice, warning or deprecation from the plugin', $pluginErrors === []);
foreach ($pluginErrors as $error) {
    echo "      {$error}".PHP_EOL;
}

echo PHP_EOL.($failures === 0 ? '✅ All checks passed' : "❌ {$failures} check(s) failed").PHP_EOL;
exit($failures === 0 ? 0 : 1);
