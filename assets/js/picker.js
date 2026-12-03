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
	});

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
		const point = empty ? null : { x: clamp(x), y: clamp(y), source: 'manual' };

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

	const commitLater = (picker) => {
		clearTimeout(timers.get(picker));
		timers.set(
			picker,
			setTimeout(() => {
				if (config && picker.closest('form#post')) {
					saveViaRest(picker);

					return;
				}

				const event = new Event('change', { bubbles: true });
				settled.add(event);
				parts(picker).y.dispatchEvent(event);
			}, SETTLE_MS),
		);
	};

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

	const setFromPointer = (picker, image, event) => {
		const rect = image.getBoundingClientRect();
		const { x, y } = parts(picker);

		x.value = percent((event.clientX - rect.left) / rect.width);
		y.value = percent((event.clientY - rect.top) / rect.height);
		moveMarker(picker);
	};

	// Press, move, release: the point follows the pointer and is saved on release.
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
		setFromPointer(picker, image, event);

		const move = (moveEvent) => setFromPointer(picker, image, moveEvent);
		const end = (endEvent) => {
			image.removeEventListener('pointermove', move);
			image.removeEventListener('pointerup', end);
			image.removeEventListener('pointercancel', end);
			picker.classList.remove('is-dragging');

			if (endEvent.type === 'pointerup') {
				setFromPointer(picker, image, endEvent);
			}

			commitLater(picker);
		};

		image.addEventListener('pointermove', move);
		image.addEventListener('pointerup', end);
		image.addEventListener('pointercancel', end);
	});

	document.addEventListener('input', (event) => {
		const picker = event.target.closest?.('.afp-picker');

		if (picker) {
			moveMarker(picker);
			setStatus(picker, '');
		}
	});
})();
