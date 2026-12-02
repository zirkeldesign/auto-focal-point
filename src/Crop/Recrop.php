<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Crop;

use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Generates an image's sub-sizes again after its focal point changed.
 *
 * Same path as `wp media regenerate`: start from the original upload, so a
 * scaled-down "-scaled" copy is rebuilt rather than cropped a second time. An
 * image edited in core's image editor starts from the edited file instead, or
 * the recrop would undo the edit.
 */
final class Recrop
{
    public const RETRY_HOOK = 'auto_focal_point_recrop';

    private const LOCK_KEY = '_auto_focal_point_lock';

    private const LOCK_SECONDS = 300;

    private const RETRY_DELAY = 30;

    private static bool $running = false;

    public static function register(): void
    {
        add_action(self::RETRY_HOOK, static function (mixed $attachmentId): void {
            self::run($attachmentId);
        });
        add_filter('wp_generate_attachment_metadata', [self::class, 'regenerated'], 10, 2);
    }

    /**
     * Sizes rebuilt by someone else (`wp media regenerate`, a thumbnail plugin) keep
     * their filenames too, so a cropped image gets a new revision for cache-busting.
     *
     * @return mixed the metadata, unchanged
     */
    public static function regenerated(mixed $metadata, mixed $attachmentId = 0): mixed
    {
        $attachmentId = (int) $attachmentId;

        if (! self::$running && $attachmentId > 0 && FocalPointStore::get($attachmentId) !== null) {
            CacheBust::bump($attachmentId);
        }

        return $metadata;
    }

    /**
     * Recrops when the stored point no longer sits where $before did.
     */
    public static function ifMoved(int $attachmentId, ?FocalPoint $before): bool
    {
        if (FocalPoint::samePosition($before, FocalPointStore::get($attachmentId))) {
            return false;
        }

        return self::run($attachmentId);
    }

    public static function run(mixed $attachmentId): bool
    {
        $attachmentId = (int) $attachmentId;
        $file = self::sourceFile($attachmentId);

        if ($file === null) {
            return false;
        }

        // A second request while one runs would race on the same files. Defer it:
        // cron drops a duplicate event, so a burst of saves becomes one more run.
        if (! self::lock($attachmentId)) {
            wp_schedule_single_event(time() + self::RETRY_DELAY, self::RETRY_HOOK, [$attachmentId]);

            return false;
        }

        try {
            if (! function_exists('wp_generate_attachment_metadata')) {
                require_once ABSPATH.'wp-admin/includes/image.php';
            }

            $previous = wp_get_attachment_metadata($attachmentId);
            CacheBust::deleteSiblings(dirname($file), is_array($previous) ? $previous : []);

            self::$running = true;
            $metadata = wp_generate_attachment_metadata($attachmentId, $file);
            self::$running = false;

            if ($metadata === []) {
                return false;
            }

            // Returns false when the sizes came out identical, which is still a recrop.
            wp_update_attachment_metadata($attachmentId, $metadata);
            CacheBust::bump($attachmentId);

            return true;
        } finally {
            self::$running = false;
            delete_post_meta($attachmentId, self::LOCK_KEY);
        }
    }

    private static function sourceFile(int $attachmentId): ?string
    {
        $edited = get_post_meta($attachmentId, '_wp_attachment_backup_sizes', true);
        $file = ! empty($edited) ? get_attached_file($attachmentId) : wp_get_original_image_path($attachmentId);

        return is_string($file) && $file !== '' && file_exists($file) ? $file : null;
    }

    private static function lock(int $attachmentId): bool
    {
        if (add_post_meta($attachmentId, self::LOCK_KEY, time(), true)) {
            return true;
        }

        // A lock left by a request that died mid-run expires.
        if ((int) get_post_meta($attachmentId, self::LOCK_KEY, true) > time() - self::LOCK_SECONDS) {
            return false;
        }

        update_post_meta($attachmentId, self::LOCK_KEY, time());

        return true;
    }
}
