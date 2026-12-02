/*
 * Click-to-set for the focal point field. The two number inputs hold the value;
 * this only fills them from a click and moves the marker. Delegated on document,
 * because the media modal re-renders the field after every save.
 */
(() => {
	const percent = (value) => Math.round(Math.min(1, Math.max(0, value)) * 1000) / 10;

	const moveMarker = (picker) => {
		const marker = picker.querySelector('.afp-picker__marker');
		const x = picker.querySelector('.afp-picker__x');
		const y = picker.querySelector('.afp-picker__y');

		if (!marker || !x || !y) {
			return;
		}

		marker.style.left = `${x.value === '' ? 50 : x.value}%`;
		marker.style.top = `${y.value === '' ? 50 : y.value}%`;
	};

	// The media modal saves the whole form, and the server recrops, on every
	// change. Spinner steps and repeated clicks would each start a recrop, so
	// changes from the two inputs are held back until they settle.
	const SETTLE_MS = 700;
	const timers = new WeakMap();
	const settled = new WeakSet();

	const changeLater = (input) => {
		clearTimeout(timers.get(input));
		timers.set(
			input,
			setTimeout(() => {
				const event = new Event('change', { bubbles: true });
				settled.add(event);
				input.dispatchEvent(event);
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
			changeLater(input.closest('.afp-picker').querySelector('.afp-picker__y'));
		},
		true,
	);

	document.addEventListener('click', (event) => {
		const image = event.target.closest?.('.afp-picker__frame img');
		const picker = image?.closest('.afp-picker');

		if (!picker) {
			return;
		}

		const rect = image.getBoundingClientRect();
		const x = picker.querySelector('.afp-picker__x');
		const y = picker.querySelector('.afp-picker__y');

		x.value = percent((event.clientX - rect.left) / rect.width);
		y.value = percent((event.clientY - rect.top) / rect.height);
		moveMarker(picker);

		changeLater(y);
	});

	document.addEventListener('input', (event) => {
		const picker = event.target.closest?.('.afp-picker');

		if (picker) {
			moveMarker(picker);
		}
	});
})();
