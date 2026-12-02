<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint;

/**
 * Reads and writes the focal point of an attachment.
 */
final class FocalPointStore
{
    public const META_KEY = '_auto_focal_point';

    public static function register(): void
    {
        register_post_meta('attachment', self::META_KEY, [
            'type' => 'object',
            'single' => true,
            'show_in_rest' => [
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'x' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                        'y' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                        'source' => ['type' => 'string', 'enum' => [FocalPoint::SOURCE_MANUAL, FocalPoint::SOURCE_DETECTED, FocalPoint::SOURCE_IMPORTED]],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'auth_callback' => static fn (mixed $allowed, mixed $metaKey, mixed $postId): bool => current_user_can('edit_post', (int) $postId),
            'sanitize_callback' => static fn (mixed $value): ?array => FocalPoint::fromMeta($value)?->toMeta(),
        ]);
    }

    public static function get(int $attachmentId): ?FocalPoint
    {
        return FocalPoint::fromMeta(get_post_meta($attachmentId, self::META_KEY, true));
    }

    public static function set(int $attachmentId, FocalPoint $point): void
    {
        update_post_meta($attachmentId, self::META_KEY, $point->toMeta());
    }

    public static function delete(int $attachmentId): void
    {
        delete_post_meta($attachmentId, self::META_KEY);
    }
}
