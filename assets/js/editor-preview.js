/*
 * Block editor preview of the image's focal point.
 *
 * On the front end the image's point fills in wherever a block has no focal
 * point of its own (Cover, Media & Text, Image). The editor knew nothing of it
 * and showed those blocks centred, with their "Focal point" control at 50/50.
 * This adds the same position to the preview and that control only: nothing is written into the block, so a later change in the media
 * library still reaches every block, and a point set on the block still wins.
 */
(({ hooks, compose, data, element }) => {
	const META_KEY = '_auto_focal_point';

	// Which image a block shows, and the element in its preview to position.
	const target = (name, attributes, featuredId) => {
		if (attributes.focalPoint) {
			return null;
		}

		if (name === 'core/cover' && (attributes.backgroundType ?? 'image') === 'image') {
			return { id: attributes.useFeaturedImage ? featuredId : attributes.id, selector: '.wp-block-cover__image-background' };
		}

		if (name === 'core/media-text' && attributes.imageFill && attributes.mediaType !== 'video') {
			return { id: attributes.useFeaturedImage ? featuredId : attributes.mediaId, selector: '.wp-block-media-text__media img' };
		}

		if (name === 'core/image') {
			return { id: attributes.id, selector: 'img' };
		}

		return null;
	};

	const withFocalPointPreview = compose.createHigherOrderComponent(
		(BlockEdit) => (props) => {
			const position = data.useSelect(
				(select) => {
					const featuredId = select('core/editor')?.getEditedPostAttribute?.('featured_media');
					const found = target(props.name, props.attributes, featuredId);

					if (!found?.id) {
						return null;
					}

					const point = select('core').getMedia(found.id)?.meta?.[META_KEY];

					if (typeof point?.x !== 'number' || typeof point?.y !== 'number') {
						return null;
					}

					return { point: { x: point.x, y: point.y }, selector: found.selector, css: `${Math.round(point.x * 1000) / 10}% ${Math.round(point.y * 1000) / 10}%` };
				},
				[props.name, props.attributes],
			);

			if (!position) {
				return element.createElement(BlockEdit, props);
			}

			// Cover and Media & Text get the point as a prop only, so their preview and their
			// "Focal point" control show it; the store and the saved block stay without one.
			if (props.name !== 'core/image') {
				return element.createElement(BlockEdit, { ...props, attributes: { ...props.attributes, focalPoint: position.point } });
			}

			const edit = element.createElement(BlockEdit, props);

			// The block's own preview writes an inline 50% 50% for some layouts, hence !important.
			const rule = `#block-${props.clientId} ${position.selector} { object-position: ${position.css} !important; background-position: ${position.css} !important; }`;

			return element.createElement(element.Fragment, null, edit, element.createElement('style', null, rule));
		},
		'withFocalPointPreview',
	);

	hooks.addFilter('editor.BlockEdit', 'auto-focal-point/focal-point-preview', withFocalPointPreview);

	// The media modal saves over admin-ajax, past core-data, so the editor kept the old
	// point until a reload. Drop the cached attachment and the blocks fetch it again.
	window.jQuery?.(document).ajaxComplete((event, xhr, settings) => {
		const params = new URLSearchParams(typeof settings?.data === 'string' ? settings.data : '');

		if (params.get('action') !== 'save-attachment-compat') {
			return;
		}

		const id = Number(params.get('id'));

		if (!id) {
			return;
		}

		data.dispatch('core').invalidateResolution('getMedia', [id]);
		data.dispatch('core').invalidateResolution('getEntityRecord', ['postType', 'attachment', id]);
	});
})(window.wp);
