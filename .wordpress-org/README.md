# WordPress.org plugin directory assets

The icon, banner and screenshots shown on the plugin's WordPress.org listing. They are not part of the installed plugin.

| File | Purpose |
|---|---|
| `icon.svg` | Vector icon, deployed as-is |
| `icon-256x256.png`, `icon-128x128.png` | Raster icons |
| `banner.svg` | Banner source, not deployed |
| `banner-1544x500.png`, `banner-772x250.png` | Banners |
| `screenshot-1.png` | The focal point field in the media modal, with "Detect automatically" |
| `screenshot-2.png` | One photo, two crops: a 3:1 image size and a 2:1 object-fit crop, each without and with a focal point |

## Design

One system with the other zirkel.design plugins (`privacy-captcha-for-cap`, `regex-validation-for-gravity-forms`): the plugin colour as a flat ground, a white form, and a check in a darker shade of the same colour. In the banner the plugin name and one line on the left, and on the right the product itself rather than decoration.

- **Colour:** `#b8326e` ground, check in `#3d0d22`, tagline and photo tint `#f6c9da`. Distinct from Cap's green and Regex's orange-red.
- **Glyph:** the four corners of a crop frame with the check inside: the subject stays in frame.
- **Banner scene:** the focal point field with a photo and its marker at 60 % · 20 %, accepted, with the resulting `object-position: 60% 20%` below it.

## Regenerating the PNGs

```bash
rsvg-convert -w 256 -h 256 icon.svg -o icon-256x256.png
rsvg-convert -w 128 -h 128 icon.svg -o icon-128x128.png
rsvg-convert -w 1544 -h 500 banner.svg -o banner-1544x500.png
rsvg-convert -w 772 -h 250 banner.svg -o banner-772x250.png
```

## Screenshots

Taken in a throwaway WordPress 7.1 with Twenty Twenty-Five, with headless Chrome at 1280 px. The photo is `woman-splashing-water.webp` from Twenty Twenty-Five (public domain), uploaded twice; the 3:1 size is a demo-only `add_image_size('banner', 900, 300, true)`.
