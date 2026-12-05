<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Admin;

use WP_Post;
use ZirkelDesign\AutoFocalPoint\Crop\Recrop;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Focal point field in the media modal and on the attachment edit screen.
 *
 * Two percentage inputs carry the value, so the field works without JavaScript
 * and from the keyboard; picker.js adds click and drag on the preview and a button
 * that detects a point in the browser. The media
 * modal saves through core's attachment save path, which checks the nonce; on the
 * edit screen picker.js writes the point over REST as soon as it settles.
 */
final class FocalPointField
{
    public static function register(): void
    {
        add_filter('attachment_fields_to_edit', [self::class, 'edit'], 10, 2);
        add_filter('attachment_fields_to_save', [self::class, 'save'], 10, 2);
        add_action('wp_enqueue_media', [self::class, 'enqueue']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueOnEditScreen']);
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, array<string, mixed>>
     */
    public static function edit(array $fields, WP_Post $post): array
    {
        if (! wp_attachment_is_image($post)) {
            return $fields;
        }

        $point = FocalPointStore::get($post->ID);
        $shown = $point ?? FocalPoint::center();
        $preview = wp_get_attachment_image_url($post->ID, 'medium');
        $name = "attachments[{$post->ID}]";

        $inputs = '';

        foreach (['x' => __('Horizontal (%)', 'zirkel-image-focus'), 'y' => __('Vertical (%)', 'zirkel-image-focus')] as $axis => $label) {
            $inputs .= sprintf(
                '<label>%s <input type="number" class="small-text afp-picker__%s" name="%s[afp_%s]" value="%s" min="0" max="100" step="0.1" placeholder="50"></label> ',
                esc_html($label),
                esc_attr($axis),
                esc_attr($name),
                esc_attr($axis),
                $point === null ? '' : esc_attr((string) round($shown->{$axis} * 100, 1)),
            );
        }

        $image = $preview === false ? '' : sprintf(
            '<span class="afp-picker__frame"><img src="%s" alt="" draggable="false"><span class="afp-picker__marker" style="left: %s%%; top: %s%%"></span></span>',
            esc_url($preview),
            esc_attr((string) round($shown->x * 100, 2)),
            esc_attr((string) round($shown->y * 100, 2)),
        );

        $detect = $preview === false ? '' : sprintf(
            '<button type="button" class="button afp-picker__detect" data-failed="%s">%s</button>',
            esc_attr__('No focal point could be detected in this image.', 'zirkel-image-focus'),
            esc_html__('Detect automatically', 'zirkel-image-focus'),
        );

        $source = sprintf(
            '<input type="hidden" class="afp-picker__source" name="%s[afp_source]" value="%s">',
            esc_attr($name),
            esc_attr($point->source ?? FocalPoint::SOURCE_MANUAL),
        );

        $fields['afp_focal_point'] = [
            'label' => esc_html__('Focal point', 'zirkel-image-focus'),
            'input' => 'html',
            'html' => sprintf(
                '<div class="afp-picker" data-attachment-id="%d" data-saving="%s" data-saved="%s" data-failed="%s">%s<span class="afp-picker__inputs">%s%s%s</span><span class="afp-picker__status" role="status"></span></div>',
                $post->ID,
                esc_attr__('Saving focal point …', 'zirkel-image-focus'),
                esc_attr__('Focal point saved.', 'zirkel-image-focus'),
                esc_attr__('The focal point could not be saved. Please try again.', 'zirkel-image-focus'),
                $image,
                $inputs,
                $detect,
                $source,
            ),
            'helps' => esc_html__('Click or drag on the part of the image that must stay in frame, or let "Detect automatically" suggest a point. Leave both values empty to crop from the centre.', 'zirkel-image-focus'),
        ];

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $post
     * @param  array<string, mixed>  $attachment
     * @return array<string, mixed>
     */
    public static function save(array $post, array $attachment): array
    {
        $id = (int) ($post['ID'] ?? 0);

        if (! $id || ! current_user_can('edit_post', $id)) {
            return $post;
        }

        if (! array_key_exists('afp_x', $attachment) || ! array_key_exists('afp_y', $attachment)) {
            return $post;
        }

        $before = FocalPointStore::get($id);
        $after = self::parse($attachment['afp_x'], $attachment['afp_y'], $attachment['afp_source'] ?? null);

        if ($after === false) {
            return $post;
        }

        if ($after === null) {
            FocalPointStore::delete($id);
        } else {
            FocalPointStore::set($id, $after);
        }

        Recrop::ifMoved($id, $before);

        return $post;
    }

    /**
     * Percent inputs to a point. Null clears the point, false leaves it untouched.
     */
    public static function parse(mixed $x, mixed $y, mixed $source = null): FocalPoint|false|null
    {
        $x = is_scalar($x) ? trim((string) $x) : '';
        $y = is_scalar($y) ? trim((string) $y) : '';

        if ($x === '' && $y === '') {
            return null;
        }

        if (! is_numeric($x) || ! is_numeric($y)) {
            return false;
        }

        $source = $source === FocalPoint::SOURCE_DETECTED || $source === FocalPoint::SOURCE_IMPORTED
            ? $source
            : FocalPoint::SOURCE_MANUAL;

        return new FocalPoint((float) $x / 100, (float) $y / 100, $source);
    }

    public static function enqueue(): void
    {
        wp_enqueue_style('zirkel-image-focus-picker', \AUTO_FOCAL_POINT_URL.'assets/css/picker.css', [], \AUTO_FOCAL_POINT_VERSION);
        wp_enqueue_script('zirkel-image-focus-picker', \AUTO_FOCAL_POINT_URL.'assets/js/picker.js', ['jquery'], \AUTO_FOCAL_POINT_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    }

    public static function enqueueOnEditScreen(string $hook): void
    {
        if ($hook !== 'post.php' || get_post_type() !== 'attachment') {
            return;
        }

        self::enqueue();

        // The edit screen saves only on "Update"; the picker writes the point at once over REST instead, as the media modal does.
        wp_add_inline_script('zirkel-image-focus-picker', 'window.afpPicker = '.wp_json_encode([
            'root' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
            'metaKey' => FocalPointStore::META_KEY,
            'i18n' => [
                'saving' => __('Saving focal point …', 'zirkel-image-focus'),
                'saved' => __('Focal point saved.', 'zirkel-image-focus'),
                'failed' => __('The focal point could not be saved. It will be saved with "Update".', 'zirkel-image-focus'),
            ],
        ]).';', 'before');
    }
}
