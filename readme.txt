=== Zirkel Image Focus ===
Contributors: zirkeldesign, d.sturm
Tags: focal point, thumbnails, crop, images, object-fit
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 0.3.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set a focal point per image so every crop keeps the subject in frame, in generated thumbnails and in CSS object-fit images alike.

== Description ==

WordPress crops thumbnails from the centre of an image, and themes cut images to fit with CSS from the centre too. Faces at the edge of a photo end up cut off. **Zirkel Image Focus** stores one focal point per image and uses it everywhere the image is cropped.

= Built differently =

* **Set it in the media library.** Click or drag on the part of the image that must stay in frame, type the position in percent, or let "Detect automatically" suggest a point. The point is saved at once, in the media library and on the image's edit screen, and the cropped sizes of that image are generated again straight away.
* **Detection stays on your site.** "Detect automatically" looks for the most distinct colours and skin tones in your browser. No image is sent anywhere. It is a suggestion you can correct with one click.

* **No JavaScript on your site.** Images with a focal point get an inline `object-position`, so `object-fit: cover` keeps the subject in frame at any box size. Nothing is measured or recalculated in the browser.
* **Thumbnails crop around the subject.** Hard-cropped image sizes are cut around the focal point when they are generated. WordPress still decides whether and how large to crop; only the position moves.
* **Keeps your image editor.** The plugin does not replace WordPress's image editor, so Imagick, and plugins that build on it, keep working.
* **Works in the block editor and Elementor.** Besides images, the point also positions backgrounds: Cover with a fixed or repeated background, Group and other blocks with a background image, Media & Text set to crop to fill, and Elementor section and container backgrounds.
* **Your choices win.** A position set on the block or widget itself, such as a Cover focal point, a Group background position or an Elementor "Object Position" or background "Position", is kept. The image's focal point only fills in where nothing was chosen. An image size registered with an explicit crop position, such as top left, keeps it too.

= More from zirkel.design =

* [Privacy CAPTCHA for Cap](https://wordpress.org/plugins/privacy-captcha-for-cap/)
* [Regex Validation for Gravity Forms](https://wordpress.org/plugins/regex-validation-for-gravity-forms/)
* [Zirkel Virtual IBAN for WooCommerce](https://wordpress.org/plugins/zirkel-iban-for-woocommerce/)
* [Course Embed for Viona](https://wordpress.org/plugins/course-embed-for-viona/)

== Installation ==

1. Install and activate the plugin.
2. Moving from another focal point plugin? Run `wp zirkel-image-focus import`, then `wp media regenerate` to crop your thumbnails again.

== Frequently Asked Questions ==

= Does it change my existing thumbnails? =

Only when they are generated again. Run `wp media regenerate` or a thumbnail regeneration plugin after setting or importing focal points.

= Which editors and page builders are supported? =

Everything that outputs images through WordPress's own image functions: the block editor (Image, Gallery, Cover, Media & Text, Featured Image, Query Loop), Elementor's Image and Image Box widgets and its section and container backgrounds, WPBakery's Single Image and Gallery, and most themes. Not yet covered are images a builder prints without WordPress's image functions, such as Elementor's Image Carousel and Pro Gallery, images in a custom size typed into Elementor or WPBakery, and WPBakery row backgrounds.

= Can I move from another focal point plugin? =

Yes, from Theia Smart Thumbnails, Media Focus Point and WP SmartCrop. `wp zirkel-image-focus import` finds the points these plugins stored, even when the plugin is already deactivated, and copies them. To import from only some of them, name them: `--from=theia`, `--from=media-focus-point`, `--from=smartcrop`, or several separated by commas. From WP SmartCrop only images with SmartCrop switched on are imported.

The other plugin's data is left in place, so you can switch back. Use `--dry-run` to see how many points would be imported, and `--overwrite` to replace points that are already set.

= How good is "Detect automatically"? =

Good enough as a starting point, not a face or object recognition. It looks for the parts of the image that stand out in colour and for skin tones, and leans towards the upper third. With two subjects it picks a point between them. Check the suggestion and drag the point if needed. It only works for images served from your own site: images on a CDN or another domain cannot be read by the browser, and the field says so.

= Can my theme read the focal point? =

Yes. `auto_focal_point_get_position( $attachment_id )` returns `[ x, y ]` as fractions from the top left (`[ 0.5, 0.5 ]` is the centre), or `null` when no point is set.

= Where do I report a security issue? =

Please report security issues privately at https://github.com/zirkeldesign/zirkel-image-focus/security/advisories/new, not in the public forum.

= Where do I report bugs or suggest features? =

Open an issue at https://github.com/zirkeldesign/zirkel-image-focus/issues or post in the support forum on WordPress.org.

== Screenshots ==

1. The focal point field in the media library: click or drag on the part of the image that must stay in frame, or let "Detect automatically" suggest a point.
2. One photo, two crops: without a focal point WordPress crops from the centre, with one the subject stays in frame, in generated image sizes and in CSS object-fit alike.

== Changelog ==

= 0.3.3 =
* Improved: A focal point saved in the media library shows in the open block editor at once, without reloading the page.
* Improved: The media library shows while a focal point is being saved, and blocks in the editor that use the image are greyed out until they show the new point.
* Fixed: A focal point set in the media library could jump back to the previous one before it was saved.

= 0.3.2 =
* Improved: The focal point control of Cover and Media & Text blocks shows the image's focal point instead of the centre.

= 0.3.1 =
* Improved: The block editor shows the image's focal point on Cover, Media & Text and Image blocks that have none of their own, as the published page does.

= 0.3.0 =
* Added: Import focal points from Media Focus Point and WP SmartCrop.
* Changed: One command, `wp zirkel-image-focus import`, finds and imports focal points from all supported plugins. It replaces `wp zirkel-image-focus import-theia`.

= 0.2.0 =
* Added: Drag the focal point on the preview; the marker shrinks while dragging so you can see the spot underneath.
* Added: "Detect automatically" suggests a focal point, worked out in your browser.
* Improved: On the image's edit screen the focal point is saved at once, as in the media library, so a change can no longer be lost by leaving the page without "Update".

= 0.1.1 =
* Fixed: Clicking the focal point preview always sets the point; a small mouse movement no longer opens the upload overlay instead.

= 0.1.0 =
* Added: Focal point picker in the media library; changing the point crops the image again.
* Added: Focal point per image, used for cropped thumbnails and as CSS object-position.
* Added: Import from Theia Smart Thumbnails with WP-CLI.
* Added: `auto_focal_point_get_position()` for themes and other plugins.
* Added: Browsers, page caches and CDNs fetch an image again after it was recropped.
* Added: WP Retina 2x's high-resolution copies are recropped too.
* Added: The same happens after `wp media regenerate` or a thumbnail plugin rebuilt an image with a focal point.
* Added: German translations (formal and informal).
* Added: Focal points for backgrounds in the block editor and Elementor, and for Media & Text images; positions chosen on the block or widget are kept.
