/**
 * The buyer chooses a pickup point in a list or on a map.
 *
 * The element has these attributes:
 * - data-shiplico-pickup-point: the address that gives the points (GET) and saves the choice (POST);
 * - data-texts: the texts, in JSON;
 * - data-headers: more HTTP headers, in JSON, if the address needs them;
 * - data-tiles and data-attribution: another map than the one of OpenStreetMap, if needed.
 *
 * The same file is in each module of Shiplico.
 */
(function () {
	'use strict';

	var TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
	var ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
	/** The shop can create the order a few seconds after it shows its page. */
	var ATTEMPTS = 5;
	var DELAY = 2000;
	var count = 0;

	function create(tag, className, text) {
		var element = document.createElement(tag);
		if (className) {
			element.className = 'shiplico-pickup__' + className;
		}
		if (text) {
			element.textContent = text;
		}

		return element;
	}

	function call(url, options) {
		return fetch(url, Object.assign({ credentials: 'same-origin' }, options)).then(function (response) {
			if (!response.ok) {
				var error = new Error('HTTP ' + response.status);
				error.status = response.status;
				throw error;
			}

			return response.json();
		});
	}

	function mount(root) {
		var url = root.getAttribute('data-shiplico-pickup-point');
		var texts = JSON.parse(root.getAttribute('data-texts'));
		var headers = Object.assign({ Accept: 'application/json' }, JSON.parse(root.getAttribute('data-headers') || '{}'));
		var id = 'shiplico-pickup-' + ++count;
		var state = null;
		var selected = null;
		var markers = {};
		var map = null;

		function find(postalCode) {
			return call(postalCode ? url + (url.indexOf('?') < 0 ? '?' : '&') + 'postalCode=' + encodeURIComponent(postalCode) : url, {
				headers: headers
			});
		}

		function start(attempt) {
			find().then(function (answer) {
				if (answer.status === 'choice') {
					state = answer;
					render();
				}
			}, function (error) {
				if (error.status === 404 && attempt < ATTEMPTS) {
					window.setTimeout(start, DELAY, attempt + 1);
				} else if (error.status !== 404) {
					// The order can need a point, so the buyer must know that something failed.
					state = { points: [], postalCode: '', chosen: null };
					render('failure');
				}
			});
		}

		function run(work) {
			root.setAttribute('aria-busy', 'true');
			root.querySelectorAll('button').forEach(function (button) {
				button.disabled = true;
			});

			return work.then(function () {
				render();
			}, function (error) {
				render(error.status === 409 ? 'late' : 'failure');
			}).then(function () {
				root.removeAttribute('aria-busy');
			});
		}

		function search(postalCode) {
			run(find(postalCode).then(function (answer) {
				selected = null;
				state = answer.status === 'choice' ? Object.assign(answer, { isChanging: true }) : Object.assign(state, { points: [], postalCode: postalCode });
			}));
		}

		function save() {
			run(call(url, {
				method: 'POST',
				headers: Object.assign({ 'Content-Type': 'application/json' }, headers),
				body: JSON.stringify({ point: selected, postalCode: state.postalCode })
			}).then(function (answer) {
				state.chosen = answer.chosen;
				state.isChanging = false;
			}));
		}

		function select(point) {
			selected = point.id;
			var input = root.querySelector('input[value="' + CSS.escape(point.id) + '"]');
			input.checked = true;
			input.closest('label').scrollIntoView({ block: 'nearest' });
			root.querySelector('.shiplico-pickup__save').disabled = false;
			Object.keys(markers).forEach(function (key) {
				markers[key].getElement().classList.toggle('is-selected', key === point.id);
				markers[key].setZIndexOffset(key === point.id ? 1000 : 0);
			});
			if (markers[point.id]) {
				map.panTo(markers[point.id].getLatLng());
			}
		}

		function render(error) {
			if (map) {
				map.remove();
				map = null;
			}
			markers = {};
			root.textContent = '';
			root.classList.add('shiplico-pickup');
			root.hidden = false;

			var title = create('h2', 'title', texts.title);
			title.id = id + '-title';
			root.setAttribute('role', 'region');
			root.setAttribute('aria-labelledby', title.id);
			root.appendChild(title);
			if (error) {
				var message = create('p', 'error', texts[error]);
				message.setAttribute('role', 'alert');
				root.appendChild(message);
			}

			if (state.chosen && !state.isChanging) {
				renderChoice();
			} else {
				renderSearch();
				renderPoints();
			}
		}

		function renderChoice() {
			var box = create('div', 'chosen');
			box.setAttribute('role', 'status');
			box.appendChild(create('strong', '', texts.saved));
			box.appendChild(create('span', '', state.chosen));
			root.appendChild(box);
			var change = create('button', 'button', texts.change);
			change.type = 'button';
			change.addEventListener('click', function () {
				state.isChanging = true;
				render();
			});
			root.appendChild(change);
		}

		function renderSearch() {
			root.appendChild(create('p', 'explanation', texts.explanation));
			var form = create('form', 'search');
			var label = create('label', '', texts.postalCode);
			var input = create('input');
			label.htmlFor = input.id = id + '-postal-code';
			input.type = 'text';
			input.required = true;
			input.maxLength = 20;
			input.autocomplete = 'postal-code';
			input.value = state.postalCode;
			form.appendChild(label);
			form.appendChild(input);
			form.appendChild(create('button', 'button', texts.search));
			form.addEventListener('submit', function (event) {
				event.preventDefault();
				search(input.value.trim());
			});
			root.appendChild(form);
		}

		function renderPoints() {
			if (state.points.length === 0) {
				var empty = create('p', 'empty', texts.empty);
				empty.setAttribute('role', 'status');
				root.appendChild(empty);

				return;
			}

			var choice = create('div', 'choice');
			var list = create('fieldset', 'points');
			list.appendChild(create('legend', '', texts.points));
			state.points.forEach(function (point) {
				var label = create('label', 'point');
				var input = create('input');
				input.type = 'radio';
				input.name = id;
				input.value = point.id;
				input.addEventListener('change', function () {
					select(point);
				});
				var text = create('span');
				text.appendChild(create('strong', '', point.name));
				text.appendChild(create('small', '', point.address));
				label.appendChild(input);
				label.appendChild(text);
				list.appendChild(label);
			});
			choice.appendChild(list);
			root.appendChild(choice);

			var button = create('button', 'button shiplico-pickup__save', texts.save);
			button.type = 'button';
			button.disabled = true;
			button.addEventListener('click', save);
			root.appendChild(button);

			renderMap(choice);
			// A new page after an error keeps the point.
			state.points.filter(function (point) {
				return point.id === selected;
			}).forEach(select);
		}

		function renderMap(choice) {
			// Some carriers do not give the positions.
			var placed = state.points.filter(function (point) {
				return typeof point.latitude === 'number' && typeof point.longitude === 'number';
			});
			if (!window.L || placed.length === 0) {
				return;
			}

			var element = create('div', 'map');
			element.setAttribute('role', 'region');
			element.setAttribute('aria-label', texts.map);
			choice.classList.add('has-map');
			choice.appendChild(element);
			map = window.L.map(element, { scrollWheelZoom: false });
			window.L.tileLayer(root.getAttribute('data-tiles') || TILES, {
				attribution: root.getAttribute('data-attribution') || ATTRIBUTION,
				maxZoom: 19,
				// The map of OpenStreetMap refuses a page that does not tell its address.
				referrerPolicy: 'strict-origin-when-cross-origin'
			}).addTo(map);
			map.fitBounds(placed.map(function (point) {
				return [point.latitude, point.longitude];
			}), { padding: [30, 30], maxZoom: 15 });
			placed.forEach(function (point) {
				markers[point.id] = window.L.marker([point.latitude, point.longitude], {
					alt: point.name,
					title: point.name,
					icon: window.L.divIcon({ className: 'shiplico-pickup__marker', iconSize: [28, 28], iconAnchor: [14, 32] })
				}).addTo(map).on('click', function () {
					select(point);
				});
			});
		}

		// The page can hold several closed orders, so an order that nobody opens asks for nothing.
		var observer = new IntersectionObserver(function (entries) {
			if (entries.some(function (entry) {
				return entry.isIntersecting;
			})) {
				observer.disconnect();
				start(1);
			}
		}, { rootMargin: '100%' });
		observer.observe(root.parentElement);
	}

	function mountAll() {
		document.querySelectorAll('[data-shiplico-pickup-point]').forEach(function (root) {
			if (!root.hasAttribute('data-ready')) {
				root.setAttribute('data-ready', '');
				mount(root);
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', mountAll);
	} else {
		mountAll();
	}
	window.ShiplicoPickupPoint = { mountAll: mountAll };
})();
