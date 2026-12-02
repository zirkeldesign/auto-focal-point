<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Crop;

use WP_Post;
use WP_REST_Request;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

/**
 * Recrops when the focal point is changed through the REST API.
 *
 * Only REST updates that carry the meta key take part. Writes from PHP, such as
 * the Theia import, never recrop on their own, so a bulk import does not
 * regenerate every image in one request.
 */
final class RestRecrop
{
    /** @var array<int, ?FocalPoint> point per attachment before the request wrote it */
    private static array $before = [];

    public static function register(): void
    {
        add_filter('rest_pre_insert_attachment', [self::class, 'remember'], 10, 2);
        add_action('rest_after_insert_attachment', [self::class, 'recrop'], 10, 3);
    }

    /**
     * Runs before core writes the meta, so the old point can still be read.
     *
     * @template T
     *
     * @param  T  $prepared
     * @return T
     */
    public static function remember(mixed $prepared, mixed $request = null): mixed
    {
        if (! $request instanceof WP_REST_Request) {
            return $prepared;
        }

        $id = (int) $request->get_param('id');

        if ($id > 0 && self::touchesFocalPoint($request)) {
            self::$before[$id] = FocalPointStore::get($id);
        }

        return $prepared;
    }

    /**
     * @param  WP_REST_Request<array<string, mixed>>  $request
     */
    public static function recrop(WP_Post $attachment, WP_REST_Request $request, bool $creating): void
    {
        if ($creating || ! array_key_exists($attachment->ID, self::$before)) {
            return;
        }

        $before = self::$before[$attachment->ID];
        unset(self::$before[$attachment->ID]);

        Recrop::ifMoved($attachment->ID, $before);
    }

    /**
     * @param  WP_REST_Request<array<string, mixed>>  $request
     */
    private static function touchesFocalPoint(WP_REST_Request $request): bool
    {
        $meta = $request->get_param('meta');

        return is_array($meta) && array_key_exists(FocalPointStore::META_KEY, $meta);
    }
}
