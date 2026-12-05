# Changelog

## Unreleased

- Renamed to Zirkel Image Focus, slug and text domain `zirkel-image-focus`, after the WordPress.org review asked for a name further from other focal point plugins. The main file is now `zirkel-image-focus.php`, so a site that updates has to activate the plugin again. The WP-CLI command is `wp zirkel-image-focus import`. Stored data, meta keys, hooks, constants and `auto_focal_point_get_position()` keep their names, so existing points stay as they are.
- The WordPress.org zip leaves out the `.po` and `.mo` files, since translate.wordpress.org delivers them; the Composer install still ships them.

## 0.3.3

- The media modal shows "Saving focal point …" from the first change and "Focal point saved." (or a failure) once its `save-attachment-compat` request returns; the strings ride on the picker as `data-*` attributes, since `window.afpPicker` exists on the edit screen only. Blocks in the editor that show that image get a semi-transparent overlay from the same moment until the refetched attachment carries the new point (`afp:saving` event from the picker, cleared after the refetch or after 15 s).
- A point changed while the modal is still saving the previous one is no longer reset when the field re-renders: the picker keeps the newest point per attachment, puts it back into the re-rendered field and saves it. The editor refetches and lifts the overlay only on `afp:saved`, once the newest point is stored. The overlay greys and softens the block (`backdrop-filter`) under a light veil and shows a spinner on a dark disc, so it reads on light and dark images alike; with reduced motion the spinner stands still.
- A point set in the media modal no longer snaps back to the stored one when the library refreshes the attachment, for instance when scrolling loads the page of the grid that holds the selected image. WordPress re-renders the field from its cached markup on the model's `add` event; the picker now puts the unsaved point back into any re-rendered field and saves from the field that is in the page, where the delayed save used to go to the detached old one and never ran. A drag also follows the pointer on `document`, so a re-render mid-drag no longer leaves it hanging or pins the point to a corner.
- A point saved in the media modal shows in the open block editor at once. The modal saves over admin-ajax (`save-attachment-compat`), past `core-data`, so the editor kept the old attachment until a reload; `editor-preview.js` now invalidates the cached attachment after that request and the blocks fetch it again.

## 0.3.2

- Cover and Media & Text get the image's point as a prop instead of a `<style>` rule, so their "Focal point" control shows it too instead of 50 / 50. The store and the saved block stay without a point; moving the control sets one on the block as before. Image keeps the `<style>` rule, it has no such control.

## 0.3.1

- The block editor previews the image's focal point on Cover, Media & Text (crop to fill) and Image blocks that have no focal point of their own (`assets/js/editor-preview.js`, an `editor.BlockEdit` filter that adds a scoped `<style>`). Nothing is written into the block. The point comes from the attachment's REST meta through `core-data`; a point changed in the media modal shows after the editor reloads.

## 0.3.0

- `wp auto-focal-point import [--from=<plugins>] [--overwrite] [--dry-run]` replaces `import-theia`. Without `--from` it imports from every plugin whose meta key holds rows on attachments, active or not; `--from` takes `theia`, `media-focus-point`, `smartcrop`, comma-separated, in that order. With several sources the first one fills an image, or the last with `--overwrite`. Sources live in `Cli/Import/` behind a `Source` interface.
- Media Focus Point: `bg_pos_desktop`, a CSS position ("60% 20%"). WP SmartCrop: `_wpsmartcrop_image_focus` (`left`/`top` in percent), only where `_wpsmartcrop_enabled` = 1.

## 0.2.0

- The picker follows the pointer: press on the preview, drag, release. The marker shrinks to 60 % while dragging, and the point is saved on release, after the same settle delay as before. Touch drags move the point instead of scrolling (`touch-action: none`).
- On the attachment edit screen the point is written through the REST API (`wp/v2/media/<id>`, meta `_auto_focal_point`) as soon as it settles, with a status line under the inputs, so it no longer waits for "Update" while the media modal saves at once. "Update" still submits the inputs; an unchanged point does not recrop again. REST config comes in through `window.afpPicker` on that screen only.
- "Detect automatically" suggests a point in the browser, without a model: Lab colour distance to the image mean on a 160 px copy of the preview, skin tones weighted up, a pull towards the upper third, and the weighted centre of the top fifth of pixels, so two subjects give a point between them. It ignores any point already set and saves the result with source `detected`, through the same path as a click. A hidden `afp_source` input carries the source; a click, drag or typed value sets it back to `manual`.

## 0.1.1

- The picker preview is no longer draggable (`draggable="false"`, `-webkit-user-drag: none`). A click with a little mouse movement started a native image drag, which the media library read as a file drop: its upload overlay appeared and no point was set.

## 0.1.0 (unreleased)

- Focal point per attachment in `_auto_focal_point`, registered for REST.
- Hard-cropped sizes are cut around the focal point via `image_resize_dimensions`, after core has sized the crop window.
- Inline `object-position` through `wp_get_attachment_image_attributes` and `wp_content_img_tag`.
- Focal point field in the media modal and on the attachment edit screen (`attachment_fields_to_edit`), percent inputs plus click-to-set in `assets/js/picker.js`. A changed point regenerates the image's sub-sizes from the original upload (`Crop/Recrop`).
- `wp auto-focal-point import-theia` copies Theia Smart Thumbnails points.
- `auto_focal_point_get_position(int $id): ?array` in `functions.php`, the public read API for themes (and the base for a `TstPostOptions` compatibility shim outside this plugin).
- Cache-busting after a recrop: `?afp=N` from `_auto_focal_point_rev` on image src, srcset and saved content src; stale `.webp`/`.avif` siblings of sub-sizes are deleted first so optimisers like EWWW write fresh ones (`Crop/CacheBust`).
- WP Retina 2x: its `@2x` copies of sub-sizes (and their `.webp`/`.avif`) are deleted before a recrop, since Retina 2x skips an existing one; `CropHooks::forget` runs last on `wp_generate_attachment_metadata`, so resizes inside that filter still crop on the point regardless of plugin load order.
- Metadata rebuilt outside our own recrop (`wp media regenerate`, thumbnail plugins) bumps the revision of an image that has a focal point, via `wp_generate_attachment_metadata`; images without a point are left alone.
- REST updates that change `_auto_focal_point` recrop (`Crop/RestRecrop`); PHP writes such as the Theia import do not.
- A recrop runs under a per-attachment lock; a save during a run is deferred to one `auto_focal_point_recrop` cron event. The picker holds changes back until clicks and spinner steps settle.
- Images edited in core's image editor recrop from the edited file instead of reverting to the original upload.
- Hook callbacks accept loose values (`null`, `''`) instead of failing on them.
- German translations (`de_DE`, `de_DE_formal`); `bin/integration-check.sh` against a throwaway WordPress.
- Editors: Media & Text "crop to fill" and Cover with a fixed or repeated background take the point when the block has no focalPoint of its own (`render_block_core/*`); blocks with background image support get it as `backgroundPosition` when none is set (`render_block_data`).
- Elementor: section/column/container backgrounds with "Position: Default" are switched to Custom at the point in `elementor/element/before_parse_css`, so Elementor writes the rule with its own selectors and breakpoints; the saved data is not touched. An Image widget with its own Object Position keeps it (`data-afp-skip` stops the content filter too). A moved point clears Elementor's CSS cache once at shutdown.
