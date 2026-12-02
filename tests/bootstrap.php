<?php

declare(strict_types=1);

/*
 * Minimal WordPress stubs for the pure logic: focal points, crop maths and style
 * merging. Hooks into a real install are checked in bin/integration-check.sh.
 *
 * ABSPATH must be defined, or autoload.php and every guarded file exit before a
 * single test runs, and the suite passes with nothing tested.
 */
if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__.'/');
}

require_once dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/functions.php';

function afp_reset_meta(): void
{
    $GLOBALS['__afp_meta'] = [];
    $GLOBALS['__afp_files'] = [];
    $GLOBALS['__afp_attachment_meta'] = [];
    $GLOBALS['__afp_generated'] = [];
    $GLOBALS['__afp_scheduled'] = [];
    $GLOBALS['__afp_uploads'] = sys_get_temp_dir();
}

if (! class_exists('WP_Post')) {
    final class WP_Post
    {
        public function __construct(public int $ID = 0) {}
    }
}

if (! class_exists('WP_REST_Request')) {
    final class WP_REST_Request
    {
        /** @param array<string, mixed> $params */
        public function __construct(private array $params = []) {}

        public function get_param(string $key): mixed
        {
            return $this->params[$key] ?? null;
        }
    }
}

if (! function_exists('add_post_meta')) {
    function add_post_meta(int $postId, string $key, mixed $value, bool $unique = false): int|false
    {
        if ($unique && isset($GLOBALS['__afp_meta'][$postId][$key])) {
            return false;
        }

        $GLOBALS['__afp_meta'][$postId][$key] = $value;

        return 1;
    }
}

if (! function_exists('add_action')) {
    function add_action(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return true;
    }
}

if (! function_exists('wp_schedule_single_event')) {
    function wp_schedule_single_event(int $timestamp, string $hook, array $args = []): bool
    {
        $GLOBALS['__afp_scheduled'][] = [$hook, $args];

        return true;
    }
}

if (! function_exists('get_attached_file')) {
    function get_attached_file(int $attachmentId): string|false
    {
        return $GLOBALS['__afp_attached'][$attachmentId] ?? false;
    }
}

if (! function_exists('wp_get_upload_dir')) {
    /** @return array{basedir: string} */
    function wp_get_upload_dir(): array
    {
        return ['basedir' => $GLOBALS['__afp_uploads']];
    }
}

if (! function_exists('add_query_arg')) {
    function add_query_arg(string $key, int|string $value, string $url): string
    {
        [$base, $query] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($query, $args);
        $args[$key] = (string) $value;

        return $base.'?'.http_build_query($args);
    }
}

if (! function_exists('wp_basename')) {
    function wp_basename(string $path): string
    {
        return basename($path);
    }
}

if (! function_exists('trailingslashit')) {
    function trailingslashit(string $path): string
    {
        return rtrim($path, '/\\').'/';
    }
}

if (! function_exists('wp_delete_file_from_directory')) {
    function wp_delete_file_from_directory(string $file, string $directory): bool
    {
        return str_starts_with($file, trailingslashit($directory)) && unlink($file);
    }
}

// Recrop stubs: the original upload path and metadata per attachment, and a log of regenerations.
if (! function_exists('wp_get_original_image_path')) {
    function wp_get_original_image_path(int $attachmentId): string|false
    {
        return $GLOBALS['__afp_files'][$attachmentId] ?? false;
    }
}

if (! function_exists('wp_get_attachment_metadata')) {
    function wp_get_attachment_metadata(int $attachmentId): array|false
    {
        return $GLOBALS['__afp_attachment_meta'][$attachmentId] ?? false;
    }
}

if (! function_exists('wp_generate_attachment_metadata')) {
    function wp_generate_attachment_metadata(int $attachmentId, string $file): array
    {
        $GLOBALS['__afp_generated'][] = $attachmentId;

        return $GLOBALS['__afp_attachment_meta'][$attachmentId] ?? ['file' => basename($file)];
    }
}

if (! function_exists('wp_update_attachment_metadata')) {
    function wp_update_attachment_metadata(int $attachmentId, array $metadata): bool
    {
        $GLOBALS['__afp_attachment_meta'][$attachmentId] = $metadata;

        return true;
    }
}

if (! function_exists('get_post_meta')) {
    function get_post_meta(int $postId, string $key = '', bool $single = false): mixed
    {
        return $GLOBALS['__afp_meta'][$postId][$key] ?? '';
    }
}

if (! function_exists('update_post_meta')) {
    function update_post_meta(int $postId, string $key, mixed $value): bool
    {
        $GLOBALS['__afp_meta'][$postId][$key] = $value;

        return true;
    }
}

if (! function_exists('delete_post_meta')) {
    function delete_post_meta(int $postId, string $key): bool
    {
        unset($GLOBALS['__afp_meta'][$postId][$key]);

        return true;
    }
}

if (! function_exists('add_filter')) {
    function add_filter(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        return true;
    }
}

if (! function_exists('image_resize_dimensions')) {
    /**
     * The crop branch of core's image_resize_dimensions(), centred, for crop=true.
     *
     * @return array<int, int>|false
     */
    function image_resize_dimensions(int $origW, int $origH, int $destW, int $destH, bool $crop = false): array|false
    {
        $newW = min($destW, $origW);
        $newH = min($destH, $origH);
        $ratio = $origW / $origH;
        $newW = $newW ?: (int) round($newH * $ratio);
        $newH = $newH ?: (int) round($newW / $ratio);
        $sizeRatio = max($newW / $origW, $newH / $origH);
        $cropW = (int) round($newW / $sizeRatio);
        $cropH = (int) round($newH / $sizeRatio);

        return [0, 0, (int) floor(($origW - $cropW) / 2), (int) floor(($origH - $cropH) / 2), $newW, $newH, $cropW, $cropH];
    }
}

afp_reset_meta();
