# Auto Focal Point

WordPress plugin that stores one focal point per image and uses it wherever the image is cropped: in hard-cropped thumbnails when they are generated, and as an inline `object-position` for `object-fit: cover`. No frontend JavaScript. Meant to replace Theia Smart Thumbnails on our sites, and to be published on wordpress.org.

## Use

- Focal point meta: `_auto_focal_point` on the attachment, `{x, y, source}` with x and y as fractions (0 = left/top). Registered with `show_in_rest`, writable by anyone who can edit the attachment.
- Import from Theia Smart Thumbnails, Media Focus Point or WP SmartCrop: `wp auto-focal-point import-theia|import-media-focus-point|import-smartcrop [--dry-run] [--overwrite]`, then `wp media regenerate`.

## Know before you touch it

- Crops go through core: `image_resize_dimensions` lets core size the crop window, then only its position moves (`src/Crop/`). The attachment being resized is remembered from `intermediate_image_sizes_advanced` and only matched when the image dimensions agree, so an unrelated resize in the same request is never moved.
- Sizes registered with an explicit crop anchor (`['left', 'top']`) are not moved. An `object-position` already in the style is not overwritten.
- `autoload.php` replaces Composer's autoloader; the release zip ships no `vendor/`.

## Develop

```sh
composer install
composer test && composer phpstan && composer format:test
composer pcp   # Plugin Check on the built zip
```
