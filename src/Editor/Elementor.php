<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Editor;

use Elementor\Plugin;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;
use ZirkelDesign\AutoFocalPoint\Frontend\ObjectPosition;

/**
 * Elementor: background images take the focal point, explicit choices win.
 *
 * A section, column or container background with "Position: Default" is switched
 * to Elementor's own "Custom" position at the image's point just before Elementor
 * builds the element's CSS, so Elementor writes the rule with its own selectors
 * and breakpoints. An Image widget with its own "Object Position" keeps it.
 * None of these hooks fire without Elementor.
 */
final class Elementor
{
    private const GROUP = 'background';

    /** @var array<int, bool> whether each widget being rendered suspended our output */
    private static array $stack = [];

    public static function register(): void
    {
        add_action('elementor/element/before_parse_css', [self::class, 'backgroundPosition'], 10, 2);
        add_action('elementor/frontend/widget/before_render', [self::class, 'beforeWidget']);
        add_action('elementor/frontend/widget/after_render', [self::class, 'afterWidget']);

        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [self::class, 'pointChanged'], 10, 3);
        }
    }

    public static function backgroundPosition(mixed $postCss, mixed $element): void
    {
        if (! is_object($element) || ! method_exists($element, 'get_settings') || ! method_exists($element, 'set_settings')) {
            return;
        }

        $settings = $element->get_settings();

        if (! is_array($settings)) {
            return;
        }

        foreach (self::positions($settings) as $key => $value) {
            $element->set_settings($key, $value);
        }
    }

    /**
     * The settings that give each device's background the image's point.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function positions(array $settings): array
    {
        $group = self::GROUP;

        if (($settings["{$group}_background"] ?? '') !== 'classic') {
            return [];
        }

        // An explicit desktop position cascades to every device; leave it all alone.
        if (! empty($settings["{$group}_position"])) {
            return [];
        }

        $changes = [];

        foreach (self::deviceSuffixes($settings) as $suffix) {
            if (! empty($settings["{$group}_position{$suffix}"])) {
                continue;
            }

            $image = $settings["{$group}_image{$suffix}"] ?? null;
            $id = is_array($image) ? (int) ($image['id'] ?? 0) : 0;
            $point = $id > 0 ? FocalPointStore::get($id) : null;

            if ($point === null || $point->isCenter()) {
                continue;
            }

            $changes["{$group}_position{$suffix}"] = 'initial';
            $changes["{$group}_xpos{$suffix}"] = self::percent($point->x);
            $changes["{$group}_ypos{$suffix}"] = self::percent($point->y);
        }

        return $changes;
    }

    public static function beforeWidget(mixed $widget): void
    {
        $data = is_object($widget) && method_exists($widget, 'get_data') ? $widget->get_data('settings') : [];
        $suspend = is_array($data) && self::hasOwnObjectPosition($data);

        if ($suspend) {
            ObjectPosition::suspend();
        }

        self::$stack[] = $suspend;
    }

    public static function afterWidget(mixed $widget): void
    {
        if (array_pop(self::$stack) === true) {
            ObjectPosition::resume();
        }
    }

    /**
     * Saved settings hold only what the editor set, so any object-position there was chosen.
     *
     * @param  array<string, mixed>  $savedSettings
     */
    public static function hasOwnObjectPosition(array $savedSettings): bool
    {
        foreach ($savedSettings as $key => $value) {
            if (preg_match('/^object-position(_[a-z_]+)?$/', (string) $key) && is_string($value) && $value !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Elementor caches each page's CSS, so a moved point must rebuild it. Cleared
     * once at the end of the request, after the last change (an import sets many).
     */
    public static function pointChanged(mixed $metaId, mixed $objectId, mixed $metaKey): void
    {
        if ($metaKey !== FocalPointStore::META_KEY || ! class_exists('\Elementor\Plugin') || has_action('shutdown', [self::class, 'clearCache']) !== false) {
            return;
        }

        add_action('shutdown', [self::class, 'clearCache']);
    }

    public static function clearCache(): void
    {
        $files = Plugin::$instance->files_manager ?? null;

        if (is_object($files) && method_exists($files, 'clear_cache')) {
            $files->clear_cache();
        }
    }

    /**
     * Desktop ('') plus every breakpoint that sets its own background image.
     *
     * @param  array<string, mixed>  $settings
     * @return array<int, string>
     */
    private static function deviceSuffixes(array $settings): array
    {
        $suffixes = [''];
        $prefix = self::GROUP.'_image_';

        foreach ($settings as $key => $value) {
            if (str_starts_with((string) $key, $prefix) && is_array($value) && ! empty($value['id'])) {
                $suffixes[] = substr((string) $key, strlen(self::GROUP.'_image'));
            }
        }

        return $suffixes;
    }

    /**
     * @return array{unit: string, size: float, sizes: array<int, mixed>}
     */
    private static function percent(float $fraction): array
    {
        return ['unit' => '%', 'size' => round($fraction * 100, 2), 'sizes' => []];
    }
}
