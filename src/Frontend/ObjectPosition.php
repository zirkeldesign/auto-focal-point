<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Frontend;

use WP_HTML_Tag_Processor;
use WP_Post;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Gives images with a focal point an inline object-position, so object-fit: cover
 * keeps the subject in frame whatever the box ratio. No JavaScript involved.
 *
 * object-position has no visible effect without object-fit, so it is safe to add
 * to every image that has a focal point. An object-position that is already set
 * (the core Cover block writes its own) is left untouched.
 */
final class ObjectPosition
{
    /** Marks an image whose position a page builder already set, so the content filter skips it too. */
    public const SKIP_ATTRIBUTE = 'data-afp-skip';

    private static int $suspended = 0;

    public static function register(): void
    {
        add_filter('wp_get_attachment_image_attributes', [self::class, 'attributes'], 10, 2);
        add_filter('wp_content_img_tag', [self::class, 'contentTag'], 10, 3);
    }

    /**
     * @param  array<string, string>  $attributes
     * @return array<string, string>
     */
    public static function attributes(array $attributes, WP_Post $attachment): array
    {
        if (self::$suspended > 0) {
            $attributes[self::SKIP_ATTRIBUTE] = '';

            return $attributes;
        }

        $point = FocalPointStore::get($attachment->ID);

        if ($point === null) {
            return $attributes;
        }

        $style = self::withPosition($attributes['style'] ?? '', $point);

        if ($style !== null) {
            $attributes['style'] = $style;
        }

        return $attributes;
    }

    public static function contentTag(mixed $tag, mixed $context = '', mixed $attachmentId = 0): mixed
    {
        if (! is_string($tag) || ! is_numeric($attachmentId) || $attachmentId <= 0) {
            return $tag;
        }

        $point = FocalPointStore::get((int) $attachmentId);

        if ($point === null) {
            return $tag;
        }

        $processor = new WP_HTML_Tag_Processor($tag);

        if (! $processor->next_tag(['tag_name' => 'IMG']) || $processor->get_attribute(self::SKIP_ATTRIBUTE) !== null) {
            return $tag;
        }

        $current = $processor->get_attribute('style');
        $style = self::withPosition(is_string($current) ? $current : '', $point);

        if ($style === null) {
            return $tag;
        }

        $processor->set_attribute('style', $style);

        return $processor->get_updated_html();
    }

    /**
     * Leave images alone while a builder element with its own position renders.
     */
    public static function suspend(): void
    {
        self::$suspended++;
    }

    public static function resume(): void
    {
        self::$suspended = max(0, self::$suspended - 1);
    }

    /**
     * The style with object-position appended, or null when nothing should change.
     */
    public static function withPosition(string $style, FocalPoint $point): ?string
    {
        if ($point->isCenter()) {
            return null;
        }

        if (preg_match('/(^|;)\s*object-position\s*:/i', $style)) {
            return null;
        }

        $style = rtrim(trim($style), ';');
        $declaration = 'object-position: '.$point->cssPosition();

        return $style === '' ? $declaration : "{$style}; {$declaration}";
    }
}
