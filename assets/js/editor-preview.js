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

	// Attachments whose point is being saved in the media modal, until the editor has the new one.
	const pending = new Set();
	const latestStart = new Map();
	const listeners = new Set();
	const notify = () => listeners.forEach((listener) => listener());
	const subscribe = (listener) => {
		listeners.add(listener);

		return () => listeners.delete(listener);
	};
	const settle = (id) => {
		pending.delete(id);
		notify();
	};

	document.addEventListener('afp:saving', (event) => {
		const id = Number(event.detail?.id);

		if (!id) {
			return;
		}

		const started = performance.now();

		pending.add(id);
		latestStart.set(id, started);
		notify();
		// Input the modal refuses to save is never reported as saved; only the newest change may time out.
		setTimeout(() => latestStart.get(id) === started && settle(id), 20000);
	});

	const withFocalPointPreview = compose.createHigherOrderComponent(
		(BlockEdit) => (props) => {
			const shown = data.useSelect(
				(select) => {
					const featuredId = select('core/editor')?.getEditedPostAttribute?.('featured_media');
					const found = target(props.name, props.attributes, featuredId);

					if (!found?.id) {
						return null;
					}

					const point = select('core').getMedia(found.id)?.meta?.[META_KEY];

					if (typeof point?.x !== 'number' || typeof point?.y !== 'number') {
						return { id: found.id, position: null };
					}

					return { id: found.id, position: { point: { x: point.x, y: point.y }, selector: found.selector, css: `${Math.round(point.x * 1000) / 10}% ${Math.round(point.y * 1000) / 10}%` } };
				},
				[props.name, props.attributes],
			);

			const busy = element.useSyncExternalStore(subscribe, () => Boolean(shown?.id && pending.has(shown.id)));
			const position = shown?.position;
			const rules = [];

			if (busy) {
				rules.push(`#block-${props.clientId} { position: relative; } #block-${props.clientId}::after { content: ""; position: absolute; inset: 0; z-index: 20; background: rgb(255 255 255 / 0.35); cursor: progress; }`);
			}

			// Cover and Media & Text get the point as a prop only, so their preview and their
			// "Focal point" control show it; the store and the saved block stay without one.
			const edit = position && props.name !== 'core/image'
				? element.createElement(BlockEdit, { ...props, attributes: { ...props.attributes, focalPoint: position.point } })
				: element.createElement(BlockEdit, props);

			if (position && props.name === 'core/image') {
				// The block's own preview writes an inline 50% 50% for some layouts, hence !important.
				rules.push(`#block-${props.clientId} ${position.selector} { object-position: ${position.css} !important; background-position: ${position.css} !important; }`);
			}

			if (!rules.length) {
				return edit;
			}

			return element.createElement(element.Fragment, null, edit, element.createElement('style', null, rules.join(' ')));
		},
		'withFocalPointPreview',
	);

	hooks.addFilter('editor.BlockEdit', 'auto-focal-point/focal-point-preview', withFocalPointPreview);

	// The media modal saves over admin-ajax, past core-data, so the editor kept the old point
	// until a reload. Once the picker reports the newest point stored, drop the cached
	// attachment; the blocks fetch it again and the overlay goes.
	document.addEventListener('afp:saved', (event) => {
		const id = Number(event.detail?.id);

		if (!id) {
			return;
		}

		data.dispatch('core').invalidateResolution('getMedia', [id]);
		data.dispatch('core').invalidateResolution('getEntityRecord', ['postType', 'attachment', id]);
		data.resolveSelect('core').getMedia(id).finally(() => settle(id));
	});

})(window.wp);
