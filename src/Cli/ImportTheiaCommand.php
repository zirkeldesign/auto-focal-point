<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli;

use WP_CLI;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Copies focal points set with Theia Smart Thumbnails.
 */
final class ImportTheiaCommand
{
    public const THEIA_META_KEY = 'theiaSmartThumbnails_position';

    /**
     * Import focal points from Theia Smart Thumbnails.
     *
     * Theia's own data stays in place, so the plugin can be switched back. Images
     * that already have a focal point keep it unless --overwrite is given. Crops
     * are not regenerated; run `wp media regenerate` afterwards.
     *
     * ## OPTIONS
     *
     * [--overwrite]
     * : Replace focal points that are already set.
     *
     * [--dry-run]
     * : Report what would be imported without writing anything.
     *
     * ## EXAMPLES
     *
     *     wp auto-focal-point import-theia --dry-run
     *     wp auto-focal-point import-theia
     *
     * @param  array<int, string>  $args
     * @param  array<string, mixed>  $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        global $wpdb;

        $overwrite = (bool) WP_CLI\Utils\get_flag_value($assocArgs, 'overwrite', false);
        $dryRun = (bool) WP_CLI\Utils\get_flag_value($assocArgs, 'dry-run', false);

        /** @var array<int, object{post_id: string, meta_value: string}> $rows */
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off CLI migration that reads every Theia row in a single query; caching would not be reused.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m
             JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment'
             WHERE m.meta_key = %s",
            self::THEIA_META_KEY,
        ));

        $imported = 0;
        $skipped = 0;
        $invalid = 0;

        foreach ($rows as $row) {
            $attachmentId = (int) $row->post_id;
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- maybe_unserialize() would build objects; allowed_classes=false cannot.
            $point = self::fromTheia(is_serialized($row->meta_value) ? unserialize($row->meta_value, ['allowed_classes' => false]) : $row->meta_value);

            if ($point === null) {
                $invalid++;
                WP_CLI::debug("Attachment {$attachmentId}: unreadable Theia value, skipped.", 'auto-focal-point');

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
        WP_CLI::success("{$verb} {$imported} focal points; {$skipped} already set, {$invalid} unreadable.");
    }

    /**
     * Theia stores [x, y] as fractions, x first.
     */
    public static function fromTheia(mixed $value): ?FocalPoint
    {
        if (! is_array($value) || ! is_numeric($value[0] ?? null) || ! is_numeric($value[1] ?? null)) {
            return null;
        }

        return new FocalPoint((float) $value[0], (float) $value[1], FocalPoint::SOURCE_IMPORTED);
    }
}
