<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli;

use WP_CLI;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Copies focal points that another plugin stored in attachment meta.
 *
 * The other plugin's data stays in place, so it can be switched back. Images
 * that already have a focal point keep it unless --overwrite is given. Crops
 * are not regenerated; `wp media regenerate` does that afterwards.
 */
abstract class ImportCommand
{
    abstract protected function metaKey(): string;

    abstract protected function point(mixed $value, int $attachmentId): ?FocalPoint;

    abstract protected function pluginName(): string;

    /**
     * @param  array<string, mixed>  $assocArgs
     */
    protected function run(array $assocArgs): void
    {
        global $wpdb;

        $overwrite = (bool) WP_CLI\Utils\get_flag_value($assocArgs, 'overwrite', false);
        $dryRun = (bool) WP_CLI\Utils\get_flag_value($assocArgs, 'dry-run', false);

        /** @var array<int, object{post_id: string, meta_value: string}> $rows */
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off CLI migration that reads every row in a single query; caching would not be reused.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m
             JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment'
             WHERE m.meta_key = %s",
            $this->metaKey(),
        ));

        $imported = 0;
        $skipped = 0;
        $invalid = 0;

        foreach ($rows as $row) {
            $attachmentId = (int) $row->post_id;
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- maybe_unserialize() would build objects; allowed_classes=false cannot.
            $point = $this->point(is_serialized($row->meta_value) ? unserialize($row->meta_value, ['allowed_classes' => false]) : $row->meta_value, $attachmentId);

            if ($point === null) {
                $invalid++;
                WP_CLI::debug("Attachment {$attachmentId}: no usable {$this->pluginName()} value, skipped.", 'auto-focal-point');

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
        WP_CLI::success("{$verb} {$imported} focal points from {$this->pluginName()}; {$skipped} already set, {$invalid} not usable.");
    }
}
