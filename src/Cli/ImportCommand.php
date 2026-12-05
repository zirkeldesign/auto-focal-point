<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli;

use WP_CLI;
use ZirkelDesign\AutoFocalPoint\Cli\Import\MediaFocusPoint;
use ZirkelDesign\AutoFocalPoint\Cli\Import\SmartCrop;
use ZirkelDesign\AutoFocalPoint\Cli\Import\Source;
use ZirkelDesign\AutoFocalPoint\Cli\Import\Theia;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Copies focal points that other plugins stored in attachment meta.
 */
final class ImportCommand
{
    /**
     * Import focal points from other focal point plugins.
     *
     * Without --from, every plugin that has focal points stored is imported,
     * whether it is still active or not. Their data stays in place, so you can
     * switch back. Images that already have a focal point keep it unless
     * --overwrite is given; with several plugins the first one in the list
     * fills an image, or the last one with --overwrite. Crops are not
     * regenerated; run `wp media regenerate` afterwards.
     *
     * Plugins: theia (Theia Smart Thumbnails), media-focus-point (Media Focus
     * Point), smartcrop (WP SmartCrop, only images with SmartCrop switched on).
     *
     * ## OPTIONS
     *
     * [--from=<plugins>]
     * : Comma-separated plugins to import from, in this order.
     *
     * [--overwrite]
     * : Replace focal points that are already set.
     *
     * [--dry-run]
     * : Report what would be imported without writing anything.
     *
     * ## EXAMPLES
     *
     *     wp zirkel-image-focus import --dry-run
     *     wp zirkel-image-focus import
     *     wp zirkel-image-focus import --from=smartcrop,theia
     *
     * @param  array<int, string>  $args
     * @param  array<string, mixed>  $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $from = WP_CLI\Utils\get_flag_value($assocArgs, 'from', '');
        $overwrite = (bool) WP_CLI\Utils\get_flag_value($assocArgs, 'overwrite', false);
        $dryRun = (bool) WP_CLI\Utils\get_flag_value($assocArgs, 'dry-run', false);

        $sources = is_string($from) && trim($from) !== ''
            ? self::named($from)
            : array_values(array_filter(self::sources(), fn (Source $source) => self::rows($source) !== []));

        if ($sources === []) {
            WP_CLI::warning('No focal points from another plugin found.');

            return;
        }

        foreach ($sources as $source) {
            $this->import($source, $overwrite, $dryRun);
        }
    }

    /**
     * @return array<int, Source>
     */
    public static function sources(): array
    {
        return [new Theia, new MediaFocusPoint, new SmartCrop];
    }

    /**
     * @return array<int, Source>
     */
    private static function named(string $from): array
    {
        $bySlug = [];

        foreach (self::sources() as $source) {
            $bySlug[$source->slug()] = $source;
        }

        $named = [];

        foreach (array_filter(array_map('trim', explode(',', $from))) as $slug) {
            if (! isset($bySlug[$slug])) {
                WP_CLI::error("Unknown plugin \"{$slug}\". Use one of: ".implode(', ', array_keys($bySlug)).'.');
            }

            $named[] = $bySlug[$slug];
        }

        return $named;
    }

    /**
     * @return array<int, object{post_id: string, meta_value: string}>
     */
    private static function rows(Source $source): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off CLI migration that reads every row in a single query; caching would not be reused.
        return $wpdb->get_results($wpdb->prepare(
            "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m
             JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment'
             WHERE m.meta_key = %s",
            $source->metaKey(),
        ));
    }

    private function import(Source $source, bool $overwrite, bool $dryRun): void
    {
        $imported = 0;
        $skipped = 0;
        $invalid = 0;

        foreach (self::rows($source) as $row) {
            $attachmentId = (int) $row->post_id;
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- maybe_unserialize() would build objects; allowed_classes=false cannot.
            $point = $source->point(is_serialized($row->meta_value) ? unserialize($row->meta_value, ['allowed_classes' => false]) : $row->meta_value, $attachmentId);

            if ($point === null) {
                $invalid++;
                WP_CLI::debug("Attachment {$attachmentId}: no usable {$source->name()} value, skipped.", 'zirkel-image-focus');

                continue;
            }

            if (! $overwrite && FocalPointStore::get($attachmentId) !== null) {
                $skipped++;

                continue;
            }

            if (! $dryRun) {
                FocalPointStore::set($attachmentId, $point);
            }

            $imported++;
        }

        $verb = $dryRun ? 'Would import' : 'Imported';
        WP_CLI::success("{$source->name()}: {$verb} {$imported}; {$skipped} already set, {$invalid} not usable.");
    }
}
