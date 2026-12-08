/**
 * MP Calculadora de Cuotas — lógica del modal.
 *
 * Pantallas:
 *  0) Canal (opcional): "¿Dónde querés realizar la compra?" (online, sucursal...). Cada canal tiene
 *     sus propios métodos de pago.
 *  1) Métodos: "¿Cómo te gustaría realizar el pago?" con una tarjeta por método (solo si hay más de uno).
 *  2) Detalle del método elegido, según su tipo (kind):
 *     - "mp":           Mercado Pago en vivo. Tarjeta → banco → cuotas, consultadas al servidor con el
 *                       Access Token (que nunca llega al navegador).
 *     - "installments": cuotas configuradas a mano.
 *     - "single":       un solo pago (precio + descuento o recargo).
 *
 * No se pide ningún dato de la tarjeta.
 *
 * Rendimiento: el selector se construye una sola vez, los logos y datos se precargan con el primer
 * gesto del usuario, las respuestas se memorizan y el render se difiere un cuadro.
 */
(function () {
	'use strict';

	var D = window.liserMpimData;
	if (!D) {
		return;
	}

	var T = D.i18n;
	var els = {};
	var price = parseFloat(D.price) || 0;
	var priceIsFrom = !!D.isFrom;

	// Canales de venta (opcional). Con varios, cada uno trae su propia lista de métodos.
	var channels = Array.isArray(D.channels) ? D.channels : [];
	var chMulti = channels.length > 1;
	var byChannel = D.methodsByChannel || {};
	var selChannel = null;

	var cfg = Array.isArray(D.methods) ? D.methods : [];
	var hasMp = cfg.some(function (m) { return m.kind === 'mp'; });
	channels.forEach(function (c) {
		(byChannel[c.id] || []).forEach(function (m) {
			if (m.kind === 'mp') { hasMp = true; }
		});
	});
	var multi = cfg.length > 1;

	var isOpen = false;
	var lastFocus = null;
	var downOnOverlay = false;

	// Selección.
	var selMethod = (chMulti || multi) ? null : (cfg[0] || null);
	var selCard = null;
	var selIssuerId = null;

	// Mercado Pago en vivo.
	var cards = Array.isArray(D.cards) && D.cards.length ? D.cards : null;
	var cardsFailed = Array.isArray(D.cards) && !D.cards.length; // caché vacía = API caída
	var cardsLoading = false;
	var entries = null;        // [{issuer, costs}] de la tarjeta elegida
	var entriesKey = null;     // "tarjeta|monto" de las entries cargadas
	var pendingKey = null;     // consulta en curso
	var banksFor = null;       // entriesKey con que se construyó la lista de bancos
	var memo = {};
	var reqId = 0;

	var optionsFor = null;     // canal para el que se construyó la lista de métodos
	var channelsBuilt = false;
	var cardsBuilt = false;
	var logosBuilt = false;
	var imagesWarmed = false;

	var idle = window.requestIdleCallback || function (cb) { return setTimeout(cb, 200); };

	/* ---------------------------------------------------------------- íconos (SVG estáticos) */

	var PATHS = {
		card: '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
		bank: '<path d="M3 10 12 4l9 6"/><path d="M5 10v8M9.5 10v8M14.5 10v8M19 10v8"/><path d="M3 20h18"/>',
		cash: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
		wallet: '<path d="M3 7a2 2 0 0 1 2-2h13v4"/><path d="M3 7v11a2 2 0 0 0 2 2h15V9H5a2 2 0 0 1-2-2Z"/><circle cx="16.5" cy="14.5" r="1"/>',
		globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
		store: '<path d="M3 11 12 3l9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
		qr: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
		star: '<path fill="currentColor" stroke="none" d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
		back: '<path d="M15 18l-6-6 6-6"/>'
	};

	/** Íconos: solo se usan claves conocidas (nunca texto de usuario dentro del SVG). */
	function ico(name, size) {
		var key = Object.prototype.hasOwnProperty.call(PATHS, name) ? name : 'wallet';
		var s = document.createElement('span');
		s.className = 'liser-mpim-ico';
		s.setAttribute('aria-hidden', 'true');
		s.innerHTML = '<svg viewBox="0 0 24 24" width="' + size + '" height="' + size + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">' + PATHS[key] + '</svg>';
		return s;
	}

	/* ---------------------------------------------------------------- utilidades */

	var nf = null;
	var pf = null;
	try {
		nf = new Intl.NumberFormat(D.jsLocale, {
			style: 'currency',
			currency: D.currency,
			minimumFractionDigits: D.decimals,
			maximumFractionDigits: D.decimals
		});
		pf = new Intl.NumberFormat(D.jsLocale, { maximumFractionDigits: 2 });
	} catch (e) {
		nf = null;
		pf = null;
	}

	function fmt(n) {
		return nf ? nf.format(n) : D.currency + ' ' + Number(n).toFixed(D.decimals);
	}

	function pct(n) {
		return (pf ? pf.format(n) : String(n)) + '%';
	}

	function clear(el) {
		while (el.firstChild) {
			el.removeChild(el.firstChild);
		}
	}

	function h(tag, cls, text) {
		var el = document.createElement(tag);
		if (cls) {
			el.className = cls;
		}
		if (text !== undefined && text !== null) {
			el.textContent = text;
		}
		return el;
	}

	function show(el, on) {
		el.hidden = !on;
	}

	function showLoading(on) {
		show(els.loading, on);
		els.loadingText.textContent = on ? T.loading : '';
	}

	function showError(msg) {
		els.error.textContent = msg || '';
		show(els.error, !!msg);
	}

	/** Lleva a la vista el bloque que acaba de aparecer (solo tras una acción del usuario). */
	function reveal(el) {
		if (!isOpen || !el || !el.scrollIntoView) {
			return;
		}
		window.requestAnimationFrame(function () {
			try {
				el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			} catch (e) { /* sin soporte: se omite */ }
		});
	}

	function adjOf(m) {
		var p = parseFloat(m.adj_percent) || 0;
		if (m.adj_type === 'discount' && p > 0) {
			return { type: 'discount', p: p, f: 1 - p / 100 };
		}
		if (m.adj_type === 'surcharge' && p > 0) {
			return { type: 'surcharge', p: p, f: 1 + p / 100 };
		}
		return { type: 'none', p: 0, f: 1 };
	}

	/** Monto sobre el que se calcula este método (precio con su descuento o recargo). */
	function amountFor(m) {
		return Math.round(price * adjOf(m).f * 100) / 100;
	}

	function adjChip(a) {
		var txt = (a.type === 'discount' ? T.discountChip : T.surchargeChip).replace('%s', pct(a.p));
		return h('span', 'liser-mpim-chip liser-mpim-chip--' + a.type, txt);
	}

	function adjNote(m, amount) {
		var a = adjOf(m);
		if (a.type === 'none') {
			return null;
		}
		var tpl = a.type === 'discount' ? T.priceWithDiscount : T.priceWithSurcharge;
		return h('p', 'liser-mpim-adjust', tpl.replace('%s', pct(a.p)) + ': ' + fmt(amount));
	}

	/* ---------------------------------------------------------------- piezas del diseño */

	/** Tarjeta destacada de precio (un solo pago): nombre, descripción y precio con ajuste. */
	function offerCard(m, amount, name, desc) {
		var a = adjOf(m);
		var card = h('div', 'liser-mpim-offer liser-mpim-offer--' + (a.type === 'none' ? 'plain' : a.type));

		var main = h('div', 'liser-mpim-offer__main');
		var nm = h('div', 'liser-mpim-offer__name');
		nm.appendChild(ico(m.icon, 18));
		nm.appendChild(h('span', '', name || m.name));
		main.appendChild(nm);
		var d = desc !== undefined ? desc : m.description;
		if (d) {
			main.appendChild(h('div', 'liser-mpim-offer__desc', d));
		}
		card.appendChild(main);

		var right = h('div', 'liser-mpim-offer__price');
		right.appendChild(h('strong', '', fmt(amount)));
		if (a.type !== 'none') {
			right.appendChild(h('s', 'liser-mpim-offer__was liser-mpim-offer__was--' + a.type, fmt(price)));
			right.appendChild(adjChip(a));
		}
		card.appendChild(right);
		return card;
	}

	/** Mejor cuota sin interés, destacada. */
	function bestCard(m, it) {
		var card = h('div', 'liser-mpim-best');
		var ic = h('span', 'liser-mpim-best__icon');
		ic.appendChild(ico(m.icon, 22));
		card.appendChild(ic);
		var main = h('div', 'liser-mpim-best__main');
		main.appendChild(h('div', 'liser-mpim-best__title', it.n + ' ' + T.installments + ' ' + T.freeOf + ' ' + fmt(it.per)));
		main.appendChild(h('div', 'liser-mpim-best__sub', T.total + ': ' + fmt(it.total) + ' \u00b7 ' + T.noInterest));
		card.appendChild(main);
		return card;
	}

	function installmentRow(it) {
		var free = it.free && it.n > 1;
		var li = h('li', 'liser-mpim-row' + (free ? ' liser-mpim-row--free' : ''));
		var left = h('div', 'liser-mpim-row__left');
		left.appendChild(h('span', 'liser-mpim-row__n', it.n + 'x'));
		left.appendChild(h('strong', 'liser-mpim-row__amount', fmt(it.per)));
		li.appendChild(left);

		var meta = h('div', 'liser-mpim-row__meta');
		meta.appendChild(h('span', 'liser-mpim-row__total', T.total + ' ' + fmt(it.total)));
		if (free) {
			meta.appendChild(h('span', 'liser-mpim-row__extra liser-mpim-row__extra--free', T.noInterest));
		} else {
			if (it.extra) {
				meta.appendChild(h('span', 'liser-mpim-row__extra', it.extra));
			}
			if (it.cft && !/^0+([.,]0+)?%$/.test(it.cft) && !it.free) {
				meta.appendChild(h('span', 'liser-mpim-row__extra', (T.cftAnnual || 'CFT') + ' ' + it.cft));
			}
		}
		li.appendChild(meta);
		return li;
	}

	/**
	 * Cuotas: aviso de ajuste, mejor cuota sin interés destacada y el resto en filas "3x".
	 * items: [{ n, per, total, free, extra, cft }]
	 */
	function renderInstallments(m, items, amount) {
		var frag = document.createDocumentFragment();
		var lead = adjNote(m, amount);
		if (lead) {
			frag.appendChild(lead);
		}

		var best = null;
		items.forEach(function (it) {
			if (it.free && it.n > 1 && (!best || it.n > best.n)) {
				best = it;
			}
		});
		if (best) {
			frag.appendChild(bestCard(m, best));
		}

		var rest = items.filter(function (it) { return it !== best; });
		if (rest.length) {
			frag.appendChild(h('div', 'liser-mpim-divider', best ? T.otherInstallments : T.installmentsTitle));
			var ul = h('ul', 'liser-mpim-list');
			rest.forEach(function (it) { ul.appendChild(installmentRow(it)); });
			frag.appendChild(ul);
		}

		clear(els.results);
		els.results.appendChild(frag);
		show(els.resultsWrap, true);
	}

	function showFoot(text, withLogos) {
		els.footText.textContent = '';
		els.footText.appendChild(ico('card', 16));
		els.footText.appendChild(h('span', '', text));
		show(els.foot, true);
		if (withLogos) {
			buildLogos();
		}
		show(els.logos, withLogos && logosBuilt);
	}

	function buildLogos() {
		if (logosBuilt || !cards) {
			return;
		}
		var frag = document.createDocumentFragment();
		var n = 0;
		cards.forEach(function (c) {
			if (n >= 14 || !c.thumb || String(c.thumb).indexOf('https://') !== 0) {
				return;
			}
			var tile = h('span', 'liser-mpim-logo');
			tile.title = c.name;
			var img = document.createElement('img');
			img.src = c.thumb;
			img.alt = c.name;
			img.width = 34;
			img.height = 22;
			img.loading = 'lazy';
			img.decoding = 'async';
			tile.appendChild(img);
			frag.appendChild(tile);
			n++;
		});
		if (n) {
			els.logos.appendChild(frag);
			logosBuilt = true;
		}
	}

	/* ---------------------------------------------------------------- render general */

	function renderPrice() {
		var txt = fmt(price);
		els.price.textContent = txt;
		els.priceB.textContent = txt;
		var showNote = D.isVariable && priceIsFrom;
		els.priceNote.textContent = showNote ? T.priceFrom : '';
		els.priceNoteB.textContent = showNote ? T.priceFrom : '';
		show(els.priceNote, showNote);
		show(els.priceNoteB, showNote);
	}

	function renderPromos() {
		var promos = D.promos || [];
		if (!promos.length) {
			show(els.promosWrap, false);
			return;
		}
		els.promosWrap.querySelector('.liser-mpim-h3').textContent = T.promos;
		var frag = document.createDocumentFragment();
		promos.forEach(function (p) {
			frag.appendChild(h('li', '', p));
		});
		clear(els.promos);
		els.promos.appendChild(frag);
		show(els.promosWrap, true);
	}

	function showScreen(which) {
		show(els.screenChannels, which === 'channels');
		show(els.screenMethods, which === 'methods');
		show(els.screenDetail, which === 'detail');
	}

	/* ---------------------------------------------------------------- pantalla 1: métodos */

	/** Tarjeta de opción (método o canal): ícono, nombre, descripción y chip. */
	function optionButton(m, withAdj) {
		var btn = h('button', 'liser-mpim-option');
		btn.type = 'button';
		btn.setAttribute('data-id', m.id);
		if (m.badge) {
			var b = h('span', 'liser-mpim-option__badge');
			b.appendChild(ico('star', 12));
			b.appendChild(document.createTextNode(m.badge));
			btn.appendChild(b);
			btn.classList.add('has-badge');
		}
		var ic = h('span', 'liser-mpim-option__icon');
		ic.appendChild(ico(m.icon, 22));
		btn.appendChild(ic);
		btn.appendChild(h('span', 'liser-mpim-option__name', m.name));
		if (m.description) {
			btn.appendChild(h('span', 'liser-mpim-option__desc', m.description));
		}
		if (withAdj) {
			var a = adjOf(m);
			if (a.type !== 'none') {
				btn.appendChild(adjChip(a));
			}
		}
		return btn;
	}

	function buildOptions() {
		var key = selChannel ? selChannel.id : '_';
		if (optionsFor === key) {
			return;
		}
		optionsFor = key;
		clear(els.methods);
		var frag = document.createDocumentFragment();
		cfg.forEach(function (m) { frag.appendChild(optionButton(m, true)); });
		els.methods.appendChild(frag);
	}

	/* ---------------------------------------------------------------- pantalla 0: canal */

	function buildChannels() {
		if (channelsBuilt) {
			return;
		}
		channelsBuilt = true;
		var frag = document.createDocumentFragment();
		channels.forEach(function (c) { frag.appendChild(optionButton(c, false)); });
		els.channels.appendChild(frag);
	}

	/** Cambia de canal: carga sus métodos y reinicia lo elegido dentro del modal. */
	function applyChannel(ch) {
		selChannel = ch;
		cfg = ch ? (byChannel[ch.id] || []) : [];
		multi = cfg.length > 1;
		selMethod = multi ? null : (cfg[0] || null);
		selCard = null;
		selIssuerId = null;
		entries = null;
		entriesKey = null;
		banksFor = null;
		reqId++;
		pendingKey = null;
	}

	function selectChannel(id) {
		var ch = null;
		channels.forEach(function (x) { if (x.id === id) { ch = x; } });
		if (!ch) {
			return;
		}
		applyChannel(ch);
		render();
		els.body.scrollTop = 0;
		var focusEl = !els.screenMethods.hidden ? els.backM : els.back;
		if (focusEl && !focusEl.hidden) {
			focusEl.focus({ preventScroll: true });
		}
	}

	function selectMethod(id) {
		var m = null;
		cfg.forEach(function (x) { if (x.id === id) { m = x; } });
		if (!m) {
			return;
		}
		selMethod = m;
		reqId++; // descarta respuestas pendientes de otro método
		pendingKey = null;
		showScreen('detail');
		renderDetail();
		els.body.scrollTop = 0;
		if (!els.back.hidden) {
			els.back.focus({ preventScroll: true });
		}
	}

	/** Un paso atrás: detalle → métodos → canales. */
	function goBack() {
		var prevId = null;
		if (selMethod && multi) {
			prevId = selMethod.id;
			selMethod = null;
		} else if (chMulti && selChannel) {
			prevId = selChannel.id;
			applyChannel(null);
		} else {
			return;
		}
		reqId++;
		pendingKey = null;
		render();
		els.body.scrollTop = 0;
		var host = els.screenChannels.hidden ? els.methods : els.channels;
		var btn = host.querySelector('[data-id="' + String(prevId).replace(/["\\]/g, '') + '"]');
		(btn || els.modal).focus({ preventScroll: true });
	}

	/* ---------------------------------------------------------------- pantalla 2: detalle */

	function hideBlocks() {
		show(els.cardsWrap, false);
		show(els.banksWrap, false);
		show(els.resultsWrap, false);
		show(els.loading, false);
		show(els.foot, false);
		clear(els.results);
	}

	function renderDetail() {
		var m = selMethod;
		if (!m) {
			return;
		}
		showError('');

		// Barra superior: volver (si hay varios métodos) o título, y el método elegido.
		var canBack = multi || chMulti;
		show(els.back, canBack);
		show(els.topTitle, !canBack && !!D.modalTitle);
		els.topTitle.textContent = D.modalTitle || '';
		clear(els.pill);
		els.pill.appendChild(ico(m.icon, 16));
		els.pill.appendChild(h('span', '', m.name));

		// En "un solo pago" el precio ya va en la tarjeta destacada.
		show(els.priceLineB, m.kind !== 'single');

		hideBlocks();

		if (m.kind === 'mp') {
			renderMp();
		} else if (m.kind === 'installments') {
			renderManualInstallments(m);
		} else {
			renderSingle(m);
		}
	}

	function renderSingle(m) {
		clear(els.results);
		els.results.appendChild(offerCard(m, amountFor(m)));
		show(els.resultsWrap, true);
	}

	function renderManualInstallments(m) {
		var amount = amountFor(m);
		var rows = m.rows || [];
		if (!rows.length) {
			clear(els.results);
			els.results.appendChild(h('p', 'liser-mpim-note', T.noData));
			show(els.resultsWrap, true);
			return;
		}
		var items = rows.map(function (r) {
			var total = amount * (1 + r.rate / 100);
			return { n: r.n, per: total / r.n, total: total, free: r.rate === 0, extra: r.rate > 0 ? T.interest + ' ' + pct(r.rate) : '', cft: '' };
		});
		renderInstallments(m, items, amount);
		showFoot(T.manualNote, false);
	}

	/* ---------------------------------------------------------------- Mercado Pago en vivo */

	function ajax(params) {
		var qs = Object.keys(params).map(function (k) {
			return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]);
		}).join('&');
		return fetch(D.ajaxUrl + '?' + qs, { credentials: 'same-origin' }).then(function (r) {
			return r.json();
		});
	}

	function warmImages() {
		if (imagesWarmed || !cards) {
			return;
		}
		imagesWarmed = true;
		// Solo las primeras (tarjetas de crédito): el resto se carga cuando se muestra la lista.
		cards.slice(0, 8).forEach(function (c) {
			if (c.thumb && String(c.thumb).indexOf('https://') === 0) {
				var img = new Image();
				img.decoding = 'async';
				img.src = c.thumb;
			}
		});
	}

	function loadCards() {
		if (!hasMp || cards || cardsLoading || cardsFailed) {
			return;
		}
		cardsLoading = true;
		function done() {
			cardsLoading = false;
			if (isOpen && selMethod && selMethod.kind === 'mp') {
				renderDetail();
			}
		}
		ajax({ action: 'liser_mpim_payment_methods' }).then(function (res) {
			if (res && res.success && res.data && res.data.length) {
				cards = res.data;
				warmImages();
			} else {
				cardsFailed = true;
			}
			done();
		}).catch(function () {
			cardsFailed = true;
			done();
		});
	}

	function buildCards() {
		if (cardsBuilt || !cards) {
			return;
		}
		cardsBuilt = true;
		var frag = document.createDocumentFragment();
		cards.forEach(function (c) {
			var btn = h('button', 'liser-mpim-card-btn');
			btn.type = 'button';
			btn.setAttribute('data-id', c.id);
			btn.setAttribute('aria-pressed', 'false');
			var logo = h('span', 'liser-mpim-card-btn__logo');
			if (c.thumb && String(c.thumb).indexOf('https://') === 0) {
				var img = document.createElement('img');
				img.src = c.thumb;
				img.alt = '';
				img.width = 40;
				img.height = 26;
				img.decoding = 'async';
				logo.appendChild(img);
			} else {
				logo.appendChild(ico('card', 22));
			}
			btn.appendChild(logo);
			btn.appendChild(h('span', 'liser-mpim-card-btn__name', c.name));
			frag.appendChild(btn);
		});
		els.picker.appendChild(frag);
	}

	function markCards() {
		Array.prototype.forEach.call(els.picker.children, function (b) {
			b.setAttribute('aria-pressed', selCard && b.getAttribute('data-id') === selCard.id ? 'true' : 'false');
		});
	}

	function issuerId(e, i) {
		var iss = e && e.issuer;
		return iss && (iss.id || iss.name) ? String(iss.id || iss.name) : 'i' + i;
	}

	function issuerIndex() {
		if (!entries || selIssuerId === null) {
			return -1;
		}
		for (var i = 0; i < entries.length; i++) {
			if (issuerId(entries[i], i) === selIssuerId) {
				return i;
			}
		}
		return -1;
	}

	function buildBanks() {
		clear(els.banks);
		toggleBanks(false);
		var frag = document.createDocumentFragment();
		entries.forEach(function (e, i) {
			var btn = h('button', 'liser-mpim-bank-btn');
			btn.type = 'button';
			btn.setAttribute('data-id', issuerId(e, i));
			btn.setAttribute('role', 'option');
			btn.setAttribute('aria-selected', 'false');
			btn.appendChild(h('span', '', bankName(e, i)));
			frag.appendChild(btn);
		});
		els.banks.appendChild(frag);
	}

	function bankName(e, i) {
		return e && e.issuer && e.issuer.name ? e.issuer.name : T.bank + ' ' + (i + 1);
	}

	function toggleBanks(openIt) {
		var isOpenList = typeof openIt === 'boolean' ? openIt : els.banks.hidden;
		show(els.banks, isOpenList);
		els.bankToggle.setAttribute('aria-expanded', isOpenList ? 'true' : 'false');
		els.bankToggle.classList.toggle('is-open', isOpenList);
	}

	function markBanks() {
		Array.prototype.forEach.call(els.banks.children, function (b) {
			b.setAttribute('aria-selected', selIssuerId !== null && b.getAttribute('data-id') === selIssuerId ? 'true' : 'false');
		});
		var idx = issuerIndex();
		els.bankValue.textContent = idx >= 0 ? bankName(entries[idx], idx) : (T.pickBank || T.bankLabel);
		els.bankToggle.classList.toggle('has-value', idx >= 0);
		// Con un solo banco no hay nada que elegir.
		els.bankToggle.disabled = entries && entries.length === 1;
	}

	function mpFallback() {
		showLoading(false);
		if (selMethod.rows && selMethod.rows.length) {
			renderManualInstallments(selMethod);
		}
		showError(T.errApi);
	}

	function renderMp() {
		if (cardsFailed) {
			mpFallback();
			return;
		}
		if (!cards) {
			showLoading(true);
			loadCards();
			return;
		}

		// 1) Tarjetas.
		buildCards();
		els.cardsWrap.querySelector('.liser-mpim-h3').textContent = T.cardLabel;
		show(els.cardsWrap, true);
		markCards();
		if (!selCard) {
			return;
		}

		var amount = amountFor(selMethod);

		// Débito: un solo pago, sin bancos ni cuotas.
		if (selCard.type === 'debit_card') {
			showLoading(false);
			show(els.banksWrap, false);
			clear(els.results);
			els.results.appendChild(offerCard(selMethod, amount, selCard.name, T.debit));
			show(els.resultsWrap, true);
			showFoot(T.dynNote, true);
			return;
		}

		// 2) Consultar bancos y cuotas de esa tarjeta.
		var key = selCard.id + '|' + amount.toFixed(2);
		if (entriesKey !== key) {
			fetchEntries(key, amount);
			return;
		}

		showLoading(false);
		if (!entries || !entries.length) {
			showError(T.errNone);
			return;
		}

		// 3) Bancos. Con un solo banco se elige solo; con varios, las cuotas esperan a que el cliente elija.
		if (entries.length === 1 && selIssuerId === null) {
			selIssuerId = issuerId(entries[0], 0);
		}
		if (banksFor !== entriesKey) {
			buildBanks();
			banksFor = entriesKey;
			reveal(els.banksWrap);
		}
		els.banksWrap.querySelector('.liser-mpim-h3').textContent = T.bankLabel;
		show(els.banksWrap, true);
		markBanks();

		// 4) Cuotas: solo después de elegir el banco.
		var idx = issuerIndex();
		if (idx < 0) {
			show(els.resultsWrap, false);
			clear(els.results);
			return;
		}
		var entry = entries[idx];
		if (!entry.costs || !entry.costs.length) {
			showError(T.errNone);
			return;
		}
		var items = entry.costs.map(function (c) {
			var rt = Number(c.rate) || 0;
			return { n: c.n, per: c.per, total: c.total, free: rt === 0, extra: rt > 0 ? T.interest + ' ' + pct(rt) : '', cft: c.cft || '' };
		});
		renderInstallments(selMethod, items, amount);
		showFoot(T.dynNote, true);
	}

	function fetchEntries(key, amount) {
		if (pendingKey === key) {
			showLoading(true);
			return;
		}
		var my = ++reqId;
		entries = null;
		entriesKey = null;
		banksFor = null;
		show(els.banksWrap, false);
		show(els.resultsWrap, false);
		clear(els.results);

		if (memo[key]) {
			entries = memo[key];
			entriesKey = key;
			renderMp();
			return;
		}

		pendingKey = key;
		showLoading(true);
		ajax({ action: 'liser_mpim_installments', pm: selCard.id, amount: amount.toFixed(2) }).then(function (res) {
			if (my !== reqId) { return; }
			pendingKey = null;
			if (!res || !res.success) {
				showLoading(false);
				showError(T.errApi);
				return;
			}
			memo[key] = res.data;
			entries = res.data;
			entriesKey = key;
			renderMp();
		}).catch(function () {
			if (my !== reqId) { return; }
			pendingKey = null;
			showLoading(false);
			showError(T.errApi);
		});
	}

	function selectCard(id) {
		var c = null;
		(cards || []).forEach(function (x) { if (x.id === id) { c = x; } });
		if (!c || c === selCard) {
			return;
		}
		selCard = c;
		selIssuerId = null;
		entries = null;
		entriesKey = null;
		banksFor = null;
		showError('');
		renderMp();
	}

	function selectBank(id) {
		toggleBanks(false);
		if (id === selIssuerId) {
			return;
		}
		selIssuerId = id;
		showError('');
		renderMp();
		reveal(els.resultsWrap);
	}

	/* ---------------------------------------------------------------- abrir / cerrar */

	function render() {
		renderPrice();
		if (chMulti && !selChannel) {
			buildChannels();
			showScreen('channels');
		} else if (multi && !selMethod) {
			buildOptions();
			if (els.topbarM) {
				show(els.topbarM, chMulti);
				els.channelPill.textContent = selChannel ? selChannel.name : '';
			}
			showScreen('methods');
		} else {
			showScreen('detail');
			renderDetail();
		}
	}

	function open() {
		if (isOpen) {
			return;
		}
		isOpen = true;
		lastFocus = document.activeElement;

		// Primer cuadro: solo cambia la clase (animación en el compositor).
		els.overlay.setAttribute('aria-hidden', 'false');
		document.documentElement.classList.add('liser-mpim-lock');
		els.overlay.classList.add('is-open');

		// El render y el foco se difieren al siguiente cuadro para no competir con la animación.
		window.requestAnimationFrame(function () {
			if (!isOpen) { return; }
			els.modal.focus({ preventScroll: true });
			render();
		});
	}

	function close() {
		if (!isOpen) {
			return;
		}
		isOpen = false;
		els.overlay.classList.remove('is-open');
		els.overlay.setAttribute('aria-hidden', 'true');
		document.documentElement.classList.remove('liser-mpim-lock');
		if (lastFocus && typeof lastFocus.focus === 'function') {
			lastFocus.focus({ preventScroll: true });
		}
	}

	function trapTab(e) {
		var nodes = els.modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
		var focusables = Array.prototype.filter.call(nodes, function (n) {
			return !n.disabled && n.offsetParent !== null;
		});
		if (!focusables.length) {
			e.preventDefault();
			els.modal.focus();
			return;
		}
		var first = focusables[0];
		var last = focusables[focusables.length - 1];
		if (e.shiftKey && (document.activeElement === first || document.activeElement === els.modal)) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	}

	function setPrice(p, isFrom) {
		var n = parseFloat(p);
		if (!isFinite(n) || n <= 0) {
			return;
		}
		price = n;
		priceIsFrom = !!isFrom;
		if (isOpen) {
			render();
		}
	}

	/* ---------------------------------------------------------------- arranque */

	function init() {
		els.overlay = document.getElementById('liser-mpim-overlay');
		if (!els.overlay || (!cfg.length && !chMulti)) {
			return;
		}
		els.modal = els.overlay.querySelector('.liser-mpim-modal');
		els.body = document.getElementById('liser-mpim-body');
		els.adminNote = document.getElementById('liser-mpim-admin-note');
		els.screenChannels = document.getElementById('liser-mpim-screen-channels');
		els.channels = document.getElementById('liser-mpim-channels');
		els.heroIconC = document.getElementById('liser-mpim-hero-icon-c');
		els.topbarM = document.getElementById('liser-mpim-topbar-m');
		els.backM = document.getElementById('liser-mpim-back-m');
		els.channelPill = document.getElementById('liser-mpim-channel-pill');
		els.screenMethods = document.getElementById('liser-mpim-screen-methods');
		els.screenDetail = document.getElementById('liser-mpim-screen-detail');
		els.heroIcon = document.getElementById('liser-mpim-hero-icon');
		els.price = document.getElementById('liser-mpim-price');
		els.priceNote = document.getElementById('liser-mpim-price-note');
		els.methods = document.getElementById('liser-mpim-methods');
		els.back = document.getElementById('liser-mpim-back');
		els.topTitle = document.getElementById('liser-mpim-topbar-title');
		els.pill = document.getElementById('liser-mpim-method-pill');
		els.priceLineB = document.getElementById('liser-mpim-priceline-b');
		els.priceB = document.getElementById('liser-mpim-price-b');
		els.priceNoteB = document.getElementById('liser-mpim-price-note-b');
		els.cardsWrap = document.getElementById('liser-mpim-cards-wrap');
		els.picker = document.getElementById('liser-mpim-picker');
		els.banksWrap = document.getElementById('liser-mpim-banks-wrap');
		els.banks = document.getElementById('liser-mpim-banks');
		els.bankToggle = document.getElementById('liser-mpim-bank-toggle');
		els.bankValue = document.getElementById('liser-mpim-bank-value');
		els.loading = document.getElementById('liser-mpim-loading');
		els.loadingText = document.getElementById('liser-mpim-loading-text');
		els.error = document.getElementById('liser-mpim-error');
		els.resultsWrap = document.getElementById('liser-mpim-results-wrap');
		els.results = document.getElementById('liser-mpim-results');
		els.foot = document.getElementById('liser-mpim-foot');
		els.footText = document.getElementById('liser-mpim-foot-text');
		els.logos = document.getElementById('liser-mpim-logos');
		els.promosWrap = document.getElementById('liser-mpim-promos-wrap');
		els.promos = document.getElementById('liser-mpim-promos');

		els.overlay.querySelector('.liser-mpim-close').setAttribute('aria-label', T.close);
		els.heroIcon.appendChild(ico('card', 28));
		els.back.appendChild(ico('back', 18));
		els.back.appendChild(h('span', '', T.back));
		els.heroIconC.appendChild(ico('store', 28));
		els.backM.appendChild(ico('back', 18));
		els.backM.appendChild(h('span', '', T.back));

		if (D.configIssue) {
			els.adminNote.textContent = D.configIssue;
			show(els.adminNote, true);
		}

		renderPrice();
		renderPromos();

		// Trabajo previo en tiempo ocioso: así el modal abre con todo listo.
		idle(function () {
			if (chMulti) { buildChannels(); } else if (multi) { buildOptions(); }
			if (hasMp && cards) {
				buildCards();
				warmImages();
			}
		});

		// Primer gesto de intención (mouse, toque o foco sobre el botón): precargar datos.
		// Se escucha solo en los botones (una vez), no en todo el documento.
		function prime() {
			loadCards();
			warmImages();
		}
		Array.prototype.forEach.call(document.querySelectorAll('.liser-mpim-open'), function (btn) {
			['pointerenter', 'touchstart', 'focus'].forEach(function (ev) {
				btn.addEventListener(ev, prime, { once: true, passive: true });
			});
		});

		// Abrir: delegado, funciona con botones del shortcode o del hook.
		document.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('.liser-mpim-open') : null;
			if (btn) {
				e.preventDefault();
				open();
			}
		});

		// Elegir método, tarjeta y banco; volver.
		els.methods.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('.liser-mpim-option') : null;
			if (b) { selectMethod(b.getAttribute('data-id')); }
		});
		els.channels.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('.liser-mpim-option') : null;
			if (b) { selectChannel(b.getAttribute('data-id')); }
		});
		els.back.addEventListener('click', goBack);
		els.backM.addEventListener('click', goBack);
		els.picker.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('.liser-mpim-card-btn') : null;
			if (b) { selectCard(b.getAttribute('data-id')); }
		});
		els.banks.addEventListener('click', function (e) {
			var b = e.target.closest ? e.target.closest('.liser-mpim-bank-btn') : null;
			if (b) { selectBank(b.getAttribute('data-id')); }
		});
		els.bankToggle.addEventListener('click', function () { toggleBanks(); });

		// Cerrar: botón, clic fuera y Escape.
		els.overlay.querySelector('.liser-mpim-close').addEventListener('click', close);

		els.overlay.addEventListener('mousedown', function (e) { downOnOverlay = e.target === els.overlay; });
		els.overlay.addEventListener('touchstart', function (e) { downOnOverlay = e.target === els.overlay; }, { passive: true });
		els.overlay.addEventListener('click', function (e) {
			if (e.target === els.overlay && downOnOverlay) {
				close();
			}
			downOnOverlay = false;
		});

		document.addEventListener('keydown', function (e) {
			if (!isOpen) { return; }
			if (e.key === 'Escape' || e.key === 'Esc') {
				e.preventDefault();
				close();
			} else if (e.key === 'Tab') {
				trapTab(e);
			}
		});

		// Deslizar hacia abajo desde la parte superior cierra el bottom sheet en móvil.
		var startY = null;
		var grip = els.modal.querySelectorAll('.liser-mpim-handle');
		Array.prototype.forEach.call(grip, function (g) {
			g.addEventListener('touchstart', function (e) { startY = e.touches[0].clientY; }, { passive: true });
			g.addEventListener('touchend', function (e) {
				if (startY !== null && e.changedTouches[0].clientY - startY > 70) {
					close();
				}
				startY = null;
			}, { passive: true });
		});

		// Productos variables: seguir el precio de la variación elegida.
		if (window.jQuery) {
			var $doc = window.jQuery(document);
			$doc.on('found_variation', 'form.variations_form', function (e, variation) {
				if (variation && variation.display_price !== undefined) {
					setPrice(variation.display_price, false);
				}
			});
			$doc.on('reset_data hide_variation', 'form.variations_form', function () {
				setPrice(D.price, D.isFrom);
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
