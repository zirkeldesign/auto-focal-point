<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Crop;

use WP_HTML_Tag_Processor;

/**
 * Makes browsers, page caches and CDNs fetch a recropped image again.
 *
 * A recrop writes the sub-sizes under the same filenames, so every URL that
 * points at them is versioned with a counter that goes up on each recrop.
 * WebP and AVIF siblings written by optimisers next to the old crops are
 * deleted first, and so are WP Retina 2x's @2x copies: EWWW, Retina 2x and
 * friends skip a file that already exists, so a stale one would keep serving
 * the old crop.
 */
final class CacheBust
{
    public const META_KEY = '_auto_focal_point_rev';

    public const QUERY_ARG = 'afp';

    private const SIBLING_EXTENSIONS = ['webp', 'avif'];

    /** WP Retina 2x writes "photo-300x200@2x.jpg" and skips one that exists. */
    private const RETINA_SUFFIX = '@2x';

    public static function register(): void
    {
        add_filter('wp_get_attachment_image_src', [self::class, 'imageSrc'], 10, 2);
        add_filter('wp_calculate_image_srcset', [self::class, 'srcset'], 10, 5);
        add_filter('wp_content_img_tag', [self::class, 'contentTag'], 10, 3);
    }

    public static function revision(int $attachmentId): int
    {
        return (int) get_post_meta($attachmentId, self::META_KEY, true);
    }

    public static function bump(int $attachmentId): void
    {
        update_post_meta($attachmentId, self::META_KEY, self::revision($attachmentId) + 1);
    }

    /**
     * Deletes the optimiser and retina siblings of every sub-size listed in the metadata.
     *
     * @param  array<string, mixed>  $metadata
     * @return array<int, string> the deleted paths
     */
    public static function deleteSiblings(string $directory, array $metadata): array
    {
        $deleted = [];
        $sizes = is_array($metadata['sizes'] ?? null) ? $metadata['sizes'] : [];

        foreach ($sizes as $size) {
            $file = is_array($size) && is_string($size['file'] ?? null) ? wp_basename($size['file']) : '';

            if ($file === '') {
                continue;
            }

            $path = trailingslashit($directory).$file;
            $uploads = wp_get_upload_dir()['basedir'];
            $stem = (string) preg_replace('/\.[^.\/]+$/', '', $path);
            $retina = $stem.self::RETINA_SUFFIX.substr($path, strlen($stem));
            $retinaStem = $stem.self::RETINA_SUFFIX;
            $siblings = [$retina];

            foreach (self::SIBLING_EXTENSIONS as $extension) {
                array_push($siblings, "{$path}.{$extension}", "{$stem}.{$extension}", "{$retina}.{$extension}", "{$retinaStem}.{$extension}");
            }

            foreach ($siblings as $sibling) {
                if ($sibling !== $path && is_file($sibling) && wp_delete_file_from_directory($sibling, $uploads)) {
                    $deleted[] = $sibling;
                }
            }
        }

        return $deleted;
    }

    public static function versioned(string $url, int $revision): string
    {
        return $revision > 0 ? add_query_arg(self::QUERY_ARG, $revision, $url) : $url;
    }

    public static function imageSrc(mixed $image, mixed $attachmentId): mixed
    {
        if (! is_array($image) || ! is_string($image[0] ?? null) || ! is_numeric($attachmentId)) {
            return $image;
        }

        $image[0] = self::versioned($image[0], self::revision((int) $attachmentId));

        return $image;
    }

    /**
     * Untyped like every callback here: a hook boundary must not fatal on what another plugin passes.
     */
    public static function srcset(mixed $sources, mixed $sizeArray = null, mixed $imageSrc = null, mixed $imageMeta = null, mixed $attachmentId = 0): mixed
    {
        $revision = is_numeric($attachmentId) ? self::revision((int) $attachmentId) : 0;

        if (! is_array($sources) || $revision === 0) {
            return $sources;
        }

        foreach ($sources as $width => $source) {
            if (is_array($source) && is_string($source['url'] ?? null)) {
                $sources[$width]['url'] = self::versioned($source['url'], $revision);
            }
        }

        return $sources;
    }

    /**
     * Post content keeps the src it was saved with, so version it on output.
     */
    public static function contentTag(mixed $tag, mixed $context = '', mixed $attachmentId = 0): mixed
    {
        $revision = is_numeric($attachmentId) && $attachmentId > 0 ? self::revision((int) $attachmentId) : 0;

        if (! is_string($tag) || $revision === 0) {
            return $tag;
        }

        $processor = new WP_HTML_Tag_Processor($tag);

        if (! $processor->next_tag(['tag_name' => 'IMG'])) {
            return $tag;
        }

        $src = $processor->get_attribute('src');

        if (! is_string($src) || $src === '') {
            return $tag;
        }

        $processor->set_attribute('src', self::versioned($src, $revision));

        return $processor->get_updated_html();
    }
}
