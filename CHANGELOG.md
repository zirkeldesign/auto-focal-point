# Changelog

## 0.1.0 (unreleased)

- Focal point per attachment in `_auto_focal_point`, registered for REST.
- Hard-cropped sizes are cut around the focal point via `image_resize_dimensions`, after core has sized the crop window.
- Inline `object-position` through `wp_get_attachment_image_attributes` and `wp_content_img_tag`.
- Focal point field in the media modal and on the attachment edit screen (`attachment_fields_to_edit`), percent inputs plus click-to-set in `assets/js/picker.js`. A changed point regenerates the image's sub-sizes from the original upload (`Crop/Recrop`).
- `wp auto-focal-point import-theia` copies Theia Smart Thumbnails points.
- Cache-busting after a recrop: `?afp=N` from `_auto_focal_point_rev` on image src, srcset and saved content src; stale `.webp`/`.avif` siblings of sub-sizes are deleted first so optimisers like EWWW write fresh ones (`Crop/CacheBust`).
- REST updates that change `_auto_focal_point` recrop (`Crop/RestRecrop`); PHP writes such as the Theia import do not.
- A recrop runs under a per-attachment lock; a save during a run is deferred to one `auto_focal_point_recrop` cron event. The picker holds changes back until clicks and spinner steps settle.
- Images edited in core's image editor recrop from the edited file instead of reverting to the original upload.
- Hook callbacks accept loose values (`null`, `''`) instead of failing on them.
- German translations (`de_DE`, `de_DE_formal`); `bin/integration-check.sh` against a throwaway WordPress.
