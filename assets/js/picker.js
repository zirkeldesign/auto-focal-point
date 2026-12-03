/*
 * Click or drag to set the focal point. The two number inputs hold the value;
 * this only fills them from the pointer and moves the marker. Delegated on
 * document, because the media modal re-renders the field after every save.
 *
 * Where a change goes depends on the screen: the media modal saves the whole
 * form on a change event, the attachment edit screen has no such save, so there
 * the point is written through the REST API (window.afpPicker, edit screen only).
 */
(() => {
	const percent = (value) => Math.round(Math.min(1, Math.max(0, value)) * 1000) / 10;
	const config = window.afpPicker;

	const parts = (picker) => ({
		marker: picker.querySelector('.afp-picker__marker'),
		x: picker.querySelector('.afp-picker__x'),
		y: picker.querySelector('.afp-picker__y'),
		status: picker.querySelector('.afp-picker__status'),
		source: picker.querySelector('.afp-picker__source'),
	});

	const setSource = (picker, value) => {
		const { source } = parts(picker);

		if (source) {
			source.value = value;
		}
	};

	const moveMarker = (picker) => {
		const { marker, x, y } = parts(picker);

		if (!marker || !x || !y) {
			return;
		}

		marker.style.left = `${x.value === '' ? 50 : x.value}%`;
		marker.style.top = `${y.value === '' ? 50 : y.value}%`;
	};

	const setStatus = (picker, text) => {
		const { status } = parts(picker);

		if (status) {
			status.textContent = text;
		}
	};

	const saveViaRest = async (picker) => {
		const x = parts(picker).x.value.trim();
		const y = parts(picker).y.value.trim();
		const empty = x === '' && y === '';

		// Half-filled or garbage input is left for the form's own save to reject.
		if (!empty && (x === '' || y === '' || Number.isNaN(Number(x)) || Number.isNaN(Number(y)))) {
			return;
		}

		const clamp = (value) => Math.min(1, Math.max(0, Number(value) / 100));
		const point = empty ? null : { x: clamp(x), y: clamp(y), source: parts(picker).source?.value || 'manual' };

		setStatus(picker, config.i18n.saving);

		try {
			const response = await fetch(`${config.root}wp/v2/media/${picker.dataset.attachmentId}`, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
				body: JSON.stringify({ meta: { [config.metaKey]: point } }),
			});

			setStatus(picker, response.ok ? config.i18n.saved : config.i18n.failed);
		} catch {
			setStatus(picker, config.i18n.failed);
		}
	};

	// Every save recrops on the server. Spinner steps, a drag and repeated clicks
	// would each start one, so changes are held back until they settle.
	const SETTLE_MS = 700;
	const timers = new WeakMap();
	const settled = new WeakSet();

	// The newest point per attachment, so a change made while the modal is still saving the
	// previous one survives the field being re-rendered with the older values.
	const latest = new Map();

	// The modal can swap the field for a fresh one at any time, so work on whichever is in the page now.
	const live = (picker) => (picker.isConnected ? picker : document.querySelector(`.afp-picker[data-attachment-id="${picker.dataset.attachmentId}"]`));

	const apply = (picker, wanted) => {
		const { x, y } = parts(picker);

		x.value = wanted.x;
		y.value = wanted.y;
		setSource(picker, wanted.source || 'manual');
		moveMarker(picker);
	};

	const commitLater = (picker) => {
		const { x, y, source } = parts(picker);

		latest.set(picker.dataset.attachmentId, { x: x.value, y: y.value, source: source?.value });
		// The modal shows nothing while it waits, saves and recrops; the status line does.
		setStatus(picker, picker.dataset.saving);
		// The block editor dims the blocks that show this image until it has the new point.
		document.dispatchEvent(new CustomEvent('afp:saving', { detail: { id: Number(picker.dataset.attachmentId) } }));
		clearTimeout(timers.get(picker));
		timers.set(
			picker,
			setTimeout(() => {
				const current = live(picker);

				if (!current) {
					return;
				}

				if (config && current.closest('form#post')) {
					saveViaRest(current);

					return;
				}

				const event = new Event('change', { bubbles: true });
				settled.add(event);
				parts(current).y.dispatchEvent(event);
			}, SETTLE_MS),
		);
	};

	// The modal re-renders the field once its save returns, so the result goes on the new one.
	window.jQuery?.(document).ajaxComplete((event, xhr, settings) => {
		const params = new URLSearchParams(typeof settings?.data === 'string' ? settings.data : '');

		if (params.get('action') !== 'save-attachment-compat' || !params.has(`attachments[${params.get('id')}][afp_x]`)) {
			return;
		}

		const id = String(Number(params.get('id')));
		const wanted = latest.get(id);
		const outdated = wanted && (wanted.x !== params.get(`attachments[${id}][afp_x]`) || wanted.y !== params.get(`attachments[${id}][afp_y]`));

		document.querySelectorAll(`.afp-picker[data-attachment-id="${id}"]`).forEach((picker) => {
			if (!outdated) {
				setStatus(picker, xhr.responseJSON?.success ? picker.dataset.saved : picker.dataset.failed);

				return;
			}

			apply(picker, wanted);
			commitLater(picker);
		});

		if (!outdated) {
			latest.delete(id);
			// The newest point is stored: the block editor can fetch it and lift its overlay.
			document.dispatchEvent(new CustomEvent('afp:saved', { detail: { id: Number(id) } }));
		}
	});

	// Any other refresh of the attachment (the library loading more items, say) re-renders the
	// field with the stored point; a newer one that is not saved yet goes back on.
	new MutationObserver((mutations) => {
		mutations.forEach((mutation) => mutation.addedNodes.forEach((node) => {
			if (node.nodeType !== 1) {
				return;
			}

			[...(node.matches('.afp-picker') ? [node] : node.querySelectorAll('.afp-picker'))].forEach((picker) => {
				const wanted = latest.get(picker.dataset.attachmentId);
				const { x, y } = parts(picker);

				if (wanted && (x.value !== wanted.x || y.value !== wanted.y)) {
					apply(picker, wanted);
					setStatus(picker, picker.dataset.saving);
				}
			});
		}));
	}).observe(document.body, { childList: true, subtree: true });

	document.addEventListener(
		'change',
		(event) => {
			const input = event.target;

			if (settled.has(event) || !input.matches?.('.afp-picker__x, .afp-picker__y')) {
				return;
			}

			event.stopImmediatePropagation();
			commitLater(input.closest('.afp-picker'));
		},
		true,
	);

	const setFromPointer = (picker, event) => {
		const image = picker?.querySelector('.afp-picker__frame img');
		const rect = image?.getBoundingClientRect();

		// A field replaced mid-drag has no size; reading it would pin the point to a corner.
		if (!rect?.width || !rect.height) {
			return;
		}

		const { x, y } = parts(picker);

		x.value = percent((event.clientX - rect.left) / rect.width);
		y.value = percent((event.clientY - rect.top) / rect.height);
		moveMarker(picker);
	};

	// Press, move, release: the point follows the pointer and is saved on release. The move and
	// release are heard on document, so a re-render during the drag does not leave it hanging.
	document.addEventListener('pointerdown', (event) => {
		const image = event.target.closest?.('.afp-picker__frame img');
		const picker = image?.closest('.afp-picker');

		if (!picker || event.button !== 0) {
			return;
		}

		event.preventDefault();
		image.setPointerCapture(event.pointerId);
		picker.classList.add('is-dragging');
		setStatus(picker, '');
		setSource(picker, 'manual');
		setFromPointer(picker, event);

		const move = (moveEvent) => moveEvent.pointerId === event.pointerId && setFromPointer(live(picker), moveEvent);
		const end = (endEvent) => {
			if (endEvent.pointerId !== event.pointerId) {
				return;
			}

			document.removeEventListener('pointermove', move);
			document.removeEventListener('pointerup', end);
			document.removeEventListener('pointercancel', end);

			const current = live(picker);

			if (!current) {
				return;
			}

			current.classList.remove('is-dragging');

			if (endEvent.type === 'pointerup') {
				setFromPointer(current, endEvent);
			}

			setSource(current, 'manual');
			commitLater(current);
		};

		document.addEventListener('pointermove', move);
		document.addEventListener('pointerup', end);
		document.addEventListener('pointercancel', end);
	});

	document.addEventListener('input', (event) => {
		const picker = event.target.closest?.('.afp-picker');

		if (picker) {
			moveMarker(picker);
			setStatus(picker, '');
			setSource(picker, 'manual');
		}
	});

	/*
	 * Detection without a model: the most distinct colours (Lab distance to the
	 * image mean), skin tones weighted up, pulled towards the upper third. The
	 * weighted centre of the top fifth of pixels is the point, so two subjects
	 * give a point between them. Any point already set is ignored.
	 */
	const lab = (r, g, b) => {
		const lin = (c) => ((c /= 255) > 0.04045 ? ((c + 0.055) / 1.055) ** 2.4 : c / 12.92);
		const [R, G, B] = [lin(r), lin(g), lin(b)];
		const f = (v) => (v > 0.008856 ? Math.cbrt(v) : 7.787 * v + 16 / 116);
		const X = f((R * 0.4124 + G * 0.3576 + B * 0.1805) / 0.95047);
		const Y = f(R * 0.2126 + G * 0.7152 + B * 0.0722);
		const Z = f((R * 0.0193 + G * 0.1192 + B * 0.9505) / 1.08883);

		return [116 * Y - 16, 500 * (X - Y), 200 * (Y - Z)];
	};

	const detect = (data, w, h) => {
		const n = w * h;
		const L = new Float32Array(n * 3);
		const mean = [0, 0, 0];

		for (let i = 0; i < n; i++) {
			const v = lab(data[i * 4], data[i * 4 + 1], data[i * 4 + 2]);
			L.set(v, i * 3);
			mean[0] += v[0] / n;
			mean[1] += v[1] / n;
			mean[2] += v[2] / n;
		}

		const score = new Float32Array(n);

		for (let y = 0; y < h; y++) {
			for (let x = 0; x < w; x++) {
				const sum = [0, 0, 0];
				let count = 0;

				// 3x3 box blur, so single noisy pixels do not count.
				for (let j = -1; j <= 1; j++) {
					for (let i = -1; i <= 1; i++) {
						const xx = x + i;
						const yy = y + j;

						if (xx < 0 || yy < 0 || xx >= w || yy >= h) {
							continue;
						}

						const o = (yy * w + xx) * 3;
						sum[0] += L[o];
						sum[1] += L[o + 1];
						sum[2] += L[o + 2];
						count++;
					}
				}

				const i = y * w + x;
				const [r, g, b] = [data[i * 4], data[i * 4 + 1], data[i * 4 + 2]];
				const length = Math.hypot(r, g, b) || 1;
				const luma = (r + g + b) / 3;
				const skin = luma < 40 || luma > 245 ? 0 : Math.max(0, 1 - Math.hypot(r / length - 0.78, g / length - 0.57, b / length - 0.44) / 0.15);
				const contrast = Math.hypot(sum[0] / count - mean[0], sum[1] / count - mean[1], sum[2] / count - mean[2]);
				const dx = x / w - 0.5;
				const dy = y / h - 0.33;

				score[i] = (contrast + 80 * skin) * Math.max(0, 1 - 2 * (dx * dx + dy * dy));
			}
		}

		const threshold = Float32Array.from(score).sort()[Math.floor(n * 0.8)];
		let total = 0;
		let sx = 0;
		let sy = 0;

		for (let i = 0; i < n; i++) {
			if (score[i] >= threshold && score[i] > 0) {
				total += score[i];
				sx += score[i] * ((i % w) + 0.5);
				sy += score[i] * (Math.floor(i / w) + 0.5);
			}
		}

		return total > 0 ? { x: sx / total / w, y: sy / total / h } : null;
	};

	document.addEventListener('click', (event) => {
		const button = event.target.closest?.('.afp-picker__detect');
		const picker = button?.closest('.afp-picker');
		const image = picker?.querySelector('.afp-picker__frame img');

		if (!image) {
			return;
		}

		event.preventDefault();

		let point = null;

		if (!image.naturalWidth) {
			setStatus(picker, button.dataset.failed);

			return;
		}

		try {
			const w = 160;
			const h = Math.max(1, Math.round((w * image.naturalHeight) / image.naturalWidth));
			const canvas = document.createElement('canvas');
			canvas.width = w;
			canvas.height = h;

			const context = canvas.getContext('2d', { willReadFrequently: true });
			context.drawImage(image, 0, 0, w, h);
			point = detect(context.getImageData(0, 0, w, h).data, w, h);
		} catch {
			// An image from another host taints the canvas; reading it throws.
		}

		if (!point) {
			setStatus(picker, button.dataset.failed);

			return;
		}

		const { x, y } = parts(picker);
		x.value = percent(point.x);
		y.value = percent(point.y);
		setSource(picker, 'detected');
		moveMarker(picker);
		setStatus(picker, '');
		commitLater(picker);
	});
})();
