/* Cacheable pages contain canonical amounts only. Visitor context is never shared-cacheable. */
(function () {
	'use strict';
	var cfg = window.glcCurrencyConfig;
	if (!cfg) return;
	var context = { base: cfg.base, currency: cfg.base, fx: null };
	function round(amount) { return Math.round((Number(amount) + Number.EPSILON) * 100) / 100; }
	function convert(amount, from, to, fx) {
		amount = Number(amount);
		if (!Number.isFinite(amount)) return null;
		if (from === to) return round(amount);
		if (!fx || !Number.isFinite(Number(fx.rate)) || Number(fx.rate) <= 0) return null;
		if (from === 'EUR' && to === 'USD') return round(amount * Number(fx.rate));
		if (from === 'USD' && to === 'EUR') return round(amount / Number(fx.rate));
		return null; // GEL insurance limits and unrelated denominations are never converted.
	}
	function format(amount, currency) {
		amount = round(amount);
		return new Intl.NumberFormat(cfg.locale || 'en', {
			style: 'currency', currency: currency,
			minimumFractionDigits: Number.isInteger(amount) ? 0 : 2, maximumFractionDigits: 2
		}).format(amount);
	}
	function hydrate(root) {
		(root || document).querySelectorAll('[data-glc-money]').forEach(function (el) {
			var source = el.getAttribute('data-currency');
			var value = convert(el.getAttribute('data-glc-money'), source, context.currency, context.fx);
			el.textContent = value === null ? format(el.getAttribute('data-glc-money'), source) : format(value, context.currency);
		});
	}
	var controller = new AbortController();
	var timer = setTimeout(function () { controller.abort(); }, 10000);
	var ready = fetch(cfg.endpoint, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal })
		.then(function (r) { if (!r.ok) throw new Error('currency'); return r.json(); })
		.then(function (data) {
			if (!data.token || !['EUR', 'USD'].includes(data.currency) || data.base !== cfg.base) throw new Error('currency');
			context = data;
			return context;
		})
		.catch(function () { return context; }) // Preserve the honest canonical HTML on failure.
		.then(function (value) { clearTimeout(timer); hydrate(); return value; });
	window.glcCurrency = { ready: ready, format: format, convert: convert, hydrate: hydrate };
})();
