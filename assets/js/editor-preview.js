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

	// A spinner on a dark disc reads on light and dark images alike; the still one is for reduced motion.
	const spinner = (spin) => `url("data:image/svg+xml,${encodeURIComponent(
		"<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'><circle cx='24' cy='24' r='22' fill='rgba(0,0,0,0.45)'/><circle cx='24' cy='24' r='12' fill='none' stroke='rgba(255,255,255,0.3)' stroke-width='4'/>" +
			`<path d='M24 12a12 12 0 0 1 12 12' fill='none' stroke='white' stroke-width='4' stroke-linecap='round'>${spin ? "<animateTransform attributeName='transform' type='rotate' from='0 24 24' to='360 24 24' dur='0.8s' repeatCount='indefinite'/>" : ''}</path></svg>`,
	)}")`;
	const SPINNER = spinner(true);
	const SPINNER_STILL = spinner(false);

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
				const overlay = `#block-${props.clientId}::after`;

				rules.push(
					`#block-${props.clientId} { position: relative; }`,
					`${overlay} { content: ""; position: absolute; inset: 0; z-index: 20; cursor: progress; background: ${SPINNER} center / 48px no-repeat, rgb(255 255 255 / 0.2); backdrop-filter: grayscale(0.6) blur(1px); }`,
					`@media (prefers-reduced-motion: reduce) { ${overlay} { background-image: ${SPINNER_STILL}; } }`,
				);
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

	hooks.addFilter('editor.BlockEdit', 'zirkel-image-focus/focal-point-preview', withFocalPointPreview);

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
