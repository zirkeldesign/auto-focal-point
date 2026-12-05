<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Editor;

use WP_Block;
use WP_HTML_Tag_Processor;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Core blocks that write their own centred position when no block focal point is set.
 *
 * Media & Text ("crop to fill") and Cover with a fixed or repeated background
 * always output "50% 50%", which the generic img filter must leave alone. The
 * block attribute tells "nothing chosen" from "chosen", so these blocks get the
 * image's point only while the block has no focalPoint of its own. Blocks with
 * background image support get it as their backgroundPosition, again only when
 * none is set.
 */
final class CoreBlocks
{
    public static function register(): void
    {
        add_filter('render_block_core/media-text', [self::class, 'mediaText'], 10, 3);
        add_filter('render_block_core/cover', [self::class, 'cover'], 10, 3);
        add_filter('render_block_data', [self::class, 'backgroundSupport']);
        add_action('enqueue_block_editor_assets', [self::class, 'enqueueEditorPreview']);
    }

    /**
     * Shows the image's focal point in the editor wherever the front end applies it.
     */
    public static function enqueueEditorPreview(): void
    {
        wp_enqueue_script(
            'zirkel-image-focus-editor-preview',
            \AUTO_FOCAL_POINT_URL.'assets/js/editor-preview.js',
            ['wp-hooks', 'wp-compose', 'wp-data', 'wp-element', 'wp-core-data'],
            \AUTO_FOCAL_POINT_VERSION,
            // In the head, so the filter is in place before the editor renders its first blocks.
            false,
        );
    }

    public static function mediaText(mixed $content, mixed $block = [], mixed $instance = null): mixed
    {
        $attrs = self::attrs($block);

        if (! is_string($content) || empty($attrs['imageFill']) || isset($attrs['focalPoint'])) {
            return $content;
        }

        $point = self::point(! empty($attrs['useFeaturedImage']) ? self::featuredId($instance) : (int) ($attrs['mediaId'] ?? 0));

        return $point === null ? $content : self::setPosition($content, 'wp-block-media-text__media', 'IMG', 'object-position', $point);
    }

    public static function cover(mixed $content, mixed $block = [], mixed $instance = null): mixed
    {
        $attrs = self::attrs($block);

        if (! is_string($content) || isset($attrs['focalPoint']) || ($attrs['backgroundType'] ?? 'image') !== 'image') {
            return $content;
        }

        // A cover without parallax or repeat renders an <img>, which the generic filter handles.
        if (empty($attrs['hasParallax']) && empty($attrs['isRepeated'])) {
            return $content;
        }

        $point = self::point(! empty($attrs['useFeaturedImage']) ? self::featuredId($instance) : (int) ($attrs['id'] ?? 0));

        return $point === null ? $content : self::setPosition($content, 'wp-block-cover__image-background', null, 'background-position', $point);
    }

    public static function backgroundSupport(mixed $block): mixed
    {
        $background = is_array($block) ? ($block['attrs']['style']['background'] ?? null) : null;

        if (! is_array($background) || ! empty($background['backgroundPosition']) || ! is_array($background['backgroundImage'] ?? null)) {
            return $block;
        }

        $point = self::point((int) ($background['backgroundImage']['id'] ?? 0));

        if ($point === null) {
            return $block;
        }

        $block['attrs']['style']['background']['backgroundPosition'] = $point->cssPosition();

        return $block;
    }

    /**
     * Sets one CSS property on the first matching element, replacing an existing value.
     */
    public static function setPosition(string $html, string $class, ?string $tagWithin, string $property, FocalPoint $point): string
    {
        $processor = new WP_HTML_Tag_Processor($html);

        if (! $processor->next_tag(['class_name' => $class])) {
            return $html;
        }

        if ($tagWithin !== null && ! $processor->next_tag(['tag_name' => $tagWithin])) {
            return $html;
        }

        $style = $processor->get_attribute('style');
        $processor->set_attribute('style', self::withDeclaration(is_string($style) ? $style : '', $property, $point->cssPosition()));

        return $processor->get_updated_html();
    }

    /**
     * Replaces or appends one declaration. Anchored on ";" before the property, so a
     * data URI elsewhere in the style (which contains ";base64,") is left intact.
     */
    public static function withDeclaration(string $style, string $property, string $value): string
    {
        $style = (string) preg_replace('/(^|;)\s*'.preg_quote($property, '/').'\s*:[^;]*/i', '$1', $style);
        $style = trim((string) preg_replace('/;\s*;/', ';', $style), " \t\n;");

        return ($style === '' ? '' : "{$style};")."{$property}:{$value};";
    }

    /**
     * @return array<string, mixed>
     */
    private static function attrs(mixed $block): array
    {
        return is_array($block) && is_array($block['attrs'] ?? null) ? $block['attrs'] : [];
    }

    private static function point(int $attachmentId): ?FocalPoint
    {
        $point = $attachmentId > 0 ? FocalPointStore::get($attachmentId) : null;

        return $point === null || $point->isCenter() ? null : $point;
    }

    private static function featuredId(mixed $instance): int
    {
        $postId = $instance instanceof WP_Block ? (int) ($instance->context['postId'] ?? 0) : 0;

        return (int) get_post_thumbnail_id($postId ?: null);
    }
}
